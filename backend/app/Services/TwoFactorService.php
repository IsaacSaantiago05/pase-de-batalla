<?php

namespace App\Services;

use App\Models\User;
use App\Support\TooManyAttempts;
use App\Support\Totp;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Segundo factor obligatorio para el administrador general (User::requiresTwoFactor): ademas de la contraseña, un
 * codigo de 6 digitos de una app de autenticacion (Totp). Los administradores de negocio entran solo con la contraseña.
 *
 * - Un administrador general que aun no lo configura recibe al entrar una sesion que solo sirve para configurarlo
 *   (token con la habilidad SETUP_ABILITY; RoleMiddleware le niega todo lo demas).
 * - Una cuenta que ya lo tiene no recibe sesion con la contraseña: recibe un `desafio` y la sesion llega al
 *   escribir el codigo (o un codigo de respaldo) en POST /api/auth/two-factor/login.
 * - Una sesion completa del panel solo se crea despues de comprobar un codigo.
 * - Desde "Mi cuenta" la cuenta cambia de telefono o pide codigos de respaldo nuevos, siempre con su contraseña y un
 *   codigo (reauthenticate).
 */
class TwoFactorService
{
    public const SETUP_ABILITY = 'dos-factores:configurar';

    public const ISSUER = 'Pase de Batalla';

    public const RECOVERY_CODES = 8;

    // Tiempo para escribir el codigo despues de la contraseña.
    public const CHALLENGE_MINUTES = 10;

    // Codigos equivocados por cuenta y por hora (desde cualquier lugar). Con 3 codigos validos entre un millon en
    // cada momento, adivinar es practicamente imposible.
    public const MAX_FAILURES_PER_HOUR = 10;

    public const SETUP_REQUIRED = 'Configura la verificación en dos pasos para continuar.';

    public const CODE_REQUIRED = 'Escribe el código de 6 dígitos de tu app de autenticación.';

    public const WRONG_CODE ='El código no es correcto. Escribe el que aparece ahora en tu app de autenticación.';

    public const WRONG_RECOVERY_CODE = 'Ese código de respaldo no es válido o ya se usó.';

    public const EXPIRED = 'Pasó demasiado tiempo. Vuelve a escribir tu correo y tu contraseña.';

    public const ALREADY_ENABLED = 'La verificación en dos pasos ya está activa en esta cuenta.';

    public const NOT_STARTED = 'Primero genera la clave para tu app de autenticación.';

    public const NOT_ENABLED = 'Esta cuenta todavía no tiene la verificación en dos pasos.';

    public const WRONG_PASSWORD = 'La contraseña actual no es correcta.';

    // Tiempo para agregar la cuenta en el telefono nuevo y escribir su primer codigo.
    public const CHANGE_MINUTES = 15;

    public const CHANGE_EXPIRED = 'La clave nueva venció o no se ha generado. Vuelve a empezar el cambio de teléfono.';

    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Sesion (token) que solo sirve para configurar el segundo factor. Las de Sanctum::actingAs en las pruebas
     * no estan guardadas en la base y cuentan como sesiones completas.
     */
    public static function isSetupOnlyToken(mixed $token): bool
    {
        return $token instanceof PersonalAccessToken && $token->exists && $token->abilities === [self::SETUP_ABILITY];
    }

    /**
     * Para entrar con contraseña: el desafio que hay que acompañar con el codigo.
     *
     * @return array{desafio: string, vence_en: int}
     */
    public function challengeFor(User $user): array
    {
        $ttl = self::CHALLENGE_MINUTES * 60;

        return [
            'desafio' => Crypt::encryptString(json_encode([
                'id' => Str::random(32),
                'usuario' => $user->id,
                'vence' => now()->getTimestamp() + $ttl,
            ], JSON_THROW_ON_ERROR)),
            'vence_en' => $ttl,
        ];
    }

    /**
     * Comprueba el codigo de la app (o uno de respaldo) del desafio. Devuelve la cuenta; la sesion la crea quien llama.
     *
     * @throws ValidationException
     */
    public function completeLogin(string $challenge, ?string $code, ?string $recoveryCode): User
    {
        $data = $this->readChallenge($challenge);
        $user = User::query()->find($data['usuario']);
        if ($user === null || ! $user->requiresTwoFactor() || ! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['desafio' => self::EXPIRED]);
        }

        $this->ensureNotLocked($user);

        $valid = $recoveryCode !== null ? $this->useRecoveryCode($user, $recoveryCode) : $this->useCode($user, (string) $code);
        if (! $valid) {
            RateLimiter::hit($this->failuresKey($user), 3600);
            $field = $recoveryCode !== null ? 'codigo_respaldo' : 'codigo';

            throw ValidationException::withMessages([$field => $recoveryCode !== null ? self::WRONG_RECOVERY_CODE : self::WRONG_CODE]);
        }

        // Cada desafio sirve para una sola sesion.
        if (! Cache::add('dos-factores:desafio:'.$data['id'], true, max(60, $data['vence'] - now()->getTimestamp() + 60))) {
            throw ValidationException::withMessages(['desafio' => self::EXPIRED]);
        }

        RateLimiter::clear($this->failuresKey($user));

        return $user;
    }

    /**
     * Clave nueva para la app de autenticacion (sin activar todavia). Pedirla de nuevo la reemplaza.
     *
     * @return array{secreto: string, uri: string, qr: string}
     */
    public function startSetup(User $user): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['dos_factores' => self::ALREADY_ENABLED]);
        }

        $secret = Totp::generateSecret();
        $user->forceFill(['dos_factores_secreto' => $secret, 'dos_factores_ultimo_paso' => null])->save();

        $uri = Totp::uri($secret, $user->correo, self::ISSUER);

        return ['secreto' => $secret, 'uri' => $uri, 'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qrSvg($uri))];
    }

    /**
     * Activa el segundo factor con el primer codigo que da la app (asi se sabe que quedo bien configurada).
     * Cierra las demas sesiones de la cuenta y devuelve los codigos de respaldo, que solo se muestran esta vez.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function confirmSetup(User $user, string $code): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['codigo' => self::ALREADY_ENABLED]);
        }

        if ($user->dos_factores_secreto === null) {
            throw ValidationException::withMessages(['codigo' => self::NOT_STARTED]);
        }

        $this->ensureNotLocked($user);

        if (! $this->useCode($user, $code)) {
            RateLimiter::hit($this->failuresKey($user), 3600);

            throw ValidationException::withMessages(['codigo' => self::WRONG_CODE]);
        }

        RateLimiter::clear($this->failuresKey($user));
        [$plain, $hashed] = $this->newRecoveryCodes();

        DB::transaction(function () use ($user, $hashed): void {
            $user->forceFill(['dos_factores_activado_en' => now(), 'dos_factores_codigos_respaldo' => $hashed])->save();
            // Ninguna sesion anterior paso por el segundo factor.
            $user->tokens()->delete();
        });

        return $plain;
    }

    /**
     * Quita el segundo factor (por ejemplo, si se perdio el telefono) y cierra todas las sesiones de la cuenta:
     * la proxima vez que entre lo configura de nuevo.
     */
    public function reset(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'dos_factores_secreto' => null,
                'dos_factores_activado_en' => null,
                'dos_factores_codigos_respaldo' => null,
                'dos_factores_ultimo_paso' => null,
            ])->save();
            $user->tokens()->delete();
        });

        Cache::forget($this->changeKey($user));
        RateLimiter::clear($this->failuresKey($user));
    }

    /**
     * Lo que ve la cuenta en "Mi cuenta": si la tiene activa, desde cuando y cuantos codigos de respaldo le quedan.
     *
     * @return array{activa: bool, activada_en: ?string, codigos_respaldo_restantes: int}
     */
    public function status(User $user): array
    {
        return [
            'activa' => $user->hasTwoFactorEnabled(),
            'activada_en' => $user->dos_factores_activado_en?->toIso8601String(),
            'codigos_respaldo_restantes' => count($user->dos_factores_codigos_respaldo ?? []),
        ];
    }

    /**
     * Antes de cambiar de telefono o de pedir codigos de respaldo nuevos, la cuenta demuestra que es ella: su
     * contraseña actual y el codigo de la app (o uno de respaldo, si perdio el telefono). La sesion abierta sola no
     * basta: quien la robara podria cambiar la verificacion a su propio telefono y quedarse con la cuenta.
     * Las contraseñas y los codigos equivocados cuentan para el mismo limite que al iniciar sesion.
     *
     * @throws ValidationException
     */
    public function reauthenticate(User $user, string $password, ?string $code, ?string $recoveryCode): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['codigo' => self::NOT_ENABLED]);
        }

        $this->ensureNotLocked($user);

        if (! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($this->failuresKey($user), 3600);

            throw ValidationException::withMessages(['password_actual' => self::WRONG_PASSWORD]);
        }

        $valid = $recoveryCode !== null ? $this->useRecoveryCode($user, $recoveryCode) : $this->useCode($user, (string) $code);
        if (! $valid) {
            RateLimiter::hit($this->failuresKey($user), 3600);
            $field = $recoveryCode !== null ? 'codigo_respaldo' : 'codigo';

            throw ValidationException::withMessages([$field => $recoveryCode !== null ? self::WRONG_RECOVERY_CODE : self::WRONG_CODE]);
        }

        RateLimiter::clear($this->failuresKey($user));
    }

    /**
     * Codigos de respaldo nuevos (despues de reauthenticate): los anteriores dejan de servir. Solo se muestran esta vez.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        [$plain, $hashed] = $this->newRecoveryCodes();
        $user->forceFill(['dos_factores_codigos_respaldo' => $hashed])->save();

        return $plain;
    }

    /**
     * Cambiar de telefono, paso 1 (despues de reauthenticate): una clave nueva que queda pendiente CHANGE_MINUTES.
     * La de siempre sigue sirviendo hasta que la nueva se confirma, asi que empezar el cambio y no terminarlo no
     * deja a nadie fuera. Pedirla otra vez reemplaza la pendiente.
     *
     * @return array{secreto: string, uri: string, qr: string, vence_en: int}
     */
    public function startChange(User $user): array
    {
        $secret = Totp::generateSecret();
        Cache::put($this->changeKey($user), Crypt::encryptString($secret), now()->addMinutes(self::CHANGE_MINUTES));

        $uri = Totp::uri($secret, $user->correo, self::ISSUER);

        return [
            'secreto' => $secret,
            'uri' => $uri,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qrSvg($uri)),
            'vence_en' => self::CHANGE_MINUTES * 60,
        ];
    }

    /**
     * Cambiar de telefono, paso 2: el primer codigo de la app del telefono nuevo. La clave nueva reemplaza a la
     * anterior, se entregan codigos de respaldo nuevos (los anteriores dejan de servir) y se cierran las demas
     * sesiones de la cuenta; la sesion `$keepTokenId`, desde la que se hizo el cambio, sigue abierta.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function confirmChange(User $user, string $code, ?int $keepTokenId): array
    {
        $pending = Cache::get($this->changeKey($user));

        try {
            $secret = is_string($pending) ? Crypt::decryptString($pending) : null;
        } catch (DecryptException) {
            $secret = null;
        }

        if ($secret === null || ! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['codigo' => self::CHANGE_EXPIRED]);
        }

        $this->ensureNotLocked($user);

        $step = Totp::match($secret, preg_replace('/\s+/', '', $code) ?? '', now()->getTimestamp());
        if ($step === null) {
            RateLimiter::hit($this->failuresKey($user), 3600);

            throw ValidationException::withMessages(['codigo' => self::WRONG_CODE]);
        }

        RateLimiter::clear($this->failuresKey($user));
        Cache::forget($this->changeKey($user));
        [$plain, $hashed] = $this->newRecoveryCodes();

        DB::transaction(function () use ($user, $secret, $step, $hashed, $keepTokenId): void {
            $user->forceFill([
                'dos_factores_secreto' => $secret,
                'dos_factores_ultimo_paso' => $step,
                'dos_factores_activado_en' => now(),
                'dos_factores_codigos_respaldo' => $hashed,
            ])->save();
            $user->tokens()->when($keepTokenId !== null, fn ($tokens) => $tokens->whereKeyNot($keepTokenId))->delete();
        });

        return $plain;
    }

    /**
     * @return array{id: string, usuario: int, vence: int}
     */
    private function readChallenge(string $challenge): array
    {
        try {
            $data = json_decode(Crypt::decryptString($challenge), true, 3, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw ValidationException::withMessages(['desafio' => self::EXPIRED]);
        }

        if (! is_array($data) || ! is_string($data['id'] ?? null) || ! is_int($data['usuario'] ?? null) || ! is_int($data['vence'] ?? null)
            || $data['vence'] < now()->getTimestamp()) {
            throw ValidationException::withMessages(['desafio' => self::EXPIRED]);
        }

        return $data;
    }

    private function useCode(User $user, string $code): bool
    {
        $secret = $user->dos_factores_secreto;
        if (! is_string($secret)) {
            return false;
        }

        $step = Totp::match($secret, preg_replace('/\s+/', '', $code) ?? '', now()->getTimestamp(), $user->dos_factores_ultimo_paso);
        if ($step === null) {
            return false;
        }

        $user->forceFill(['dos_factores_ultimo_paso' => $step])->save();

        return true;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        $hashes = $user->dos_factores_codigos_respaldo ?? [];

        foreach ($hashes as $index => $hash) {
            if (is_string($hash) && Hash::check($normalized, $hash)) {
                unset($hashes[$index]);
                $user->forceFill(['dos_factores_codigos_respaldo' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: list<string>, 1: list<string>}  Los codigos (XXXX-XXXX) y sus huellas.
     */
    private function newRecoveryCodes(): array
    {
        $plain = [];
        $hashed = [];

        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $code = '';
            for ($j = 0; $j < 8; $j++) {
                $code .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
            }

            $plain[] = substr($code, 0, 4).'-'.substr($code, 4);
            $hashed[] = Hash::make($code);
        }

        return [$plain, $hashed];
    }

    private function ensureNotLocked(User $user): void
    {
        $key = $this->failuresKey($user);
        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILURES_PER_HOUR)) {
            throw ValidationException::withMessages(['codigo' => TooManyAttempts::message(RateLimiter::availableIn($key))])->status(429);
        }
    }

    private function failuresKey(User $user): string
    {
        return 'dos-factores:fallos:'.$user->id;
    }

    // Clave nueva (cifrada) mientras se cambia de telefono.
    private function changeKey(User $user): string
    {
        return 'dos-factores:cambio:'.$user->id;
    }

    private function qrSvg(string $content): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(320, 2), new SvgImageBackEnd())))->writeString($content);
    }
}
