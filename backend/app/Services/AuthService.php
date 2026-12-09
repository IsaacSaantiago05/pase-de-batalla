<?php

namespace App\Services;

use App\Exceptions\AccessBlockedException;
use App\Models\Role;
use App\Models\User;
use App\Support\LoginCaptcha;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthService
{
    // Apps desde las que se inicia sesion. El nombre del token guarda de cual vino.
    public const APP_CLIENT = 'cliente';
    public const APP_PANEL = 'panel';
    public const APPS = [self::APP_CLIENT, self::APP_PANEL];

    // Cada app acepta solo sus cuentas: la del cliente a los clientes y el panel a los administradores.
    private const APP_ROLES = [
        self::APP_CLIENT => ['CLIENTE'],
        self::APP_PANEL => ['ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL'],
    ];

    // Lo que se le dice a quien entra con una cuenta de la otra app.
    private const WRONG_APP_MESSAGES = [
        self::APP_CLIENT => 'Esta cuenta es del panel de administración. Inicia sesión en el panel.',
        self::APP_PANEL => 'Esta cuenta es de cliente. Inicia sesión en la app de Pase de Batalla.',
    ];

    public function __construct(
        private readonly EmailVerificationService $emailVerification,
        private readonly TwoFactorService $twoFactor,
        private readonly SecurityNoticeService $securityNotices,
    ) {
    }

    /**
     * Crea la cuenta de cliente y le manda el codigo para verificar su correo.
     *
     * @return array{0: User, 1: string, 2: bool}  La cuenta, su token y si el codigo salio.
     */
    public function register(array $payload): array
    {
        $clientRole = Role::query()->where('nombre', 'CLIENTE')->firstOrFail();

        $user = DB::transaction(function () use ($payload, $clientRole) {
            $user = User::query()->create([
                'nombre' => $payload['nombre'],
                'correo' => $payload['correo'],
                'password' => $payload['password'],
                'rol_id' => $clientRole->id,
                'fecha_registro' => now(),
                'estado' => true,
            ]);

            // La cuenta nace con la constancia de que acepto los Terminos y el Aviso de Privacidad.
            $this->acceptTerms($user, $payload['terminos_version']);

            return $user;
        });

        // El registro solo existe en la app del cliente.
        $token = $user->createToken(self::APP_CLIENT)->plainTextToken;

        // El dispositivo con el que se registra queda conocido: entrar despues desde el no genera aviso.
        $this->securityNotices->rememberDevice($user);

        // La cuenta ya existe aunque el correo no salga: el codigo se puede pedir despues desde la app.
        $codeSent = $this->emailVerification->sendQuietly($user);

        return [$user->load(['role', 'legalAcceptances']), $token, $codeSent];
    }

    /**
     * Guarda que la cuenta acepto esa version de los Terminos y del Aviso de Privacidad. Repetirlo no cambia
     * nada: se conserva la fecha de la primera vez.
     */
    public function acceptTerms(User $user, string $version): User
    {
        $user->legalAcceptances()->firstOrCreate(['version' => $version], ['aceptado_en' => now()]);

        return $user->load(['role', 'legalAcceptances']);
    }

    /**
     * Inicia sesion desde una app (`$payload['app']`). Orden de las comprobaciones: credenciales, usuario
     * inactivo, cuenta que no es de esa app y negocio suspendido o dado de baja. El aviso de "esta cuenta es
     * de la otra app" solo sale con el correo y la contrasena correctos: no sirve para saber si un correo existe.
     *
     * Una cuenta desactivada, o de un negocio suspendido o dado de baja, sale con AccessBlockedException: la
     * respuesta lleva ademas si puede apelar (ver AuthController::login).
     *
     * El administrador general tiene segundo factor obligatorio (TwoFactorService): si ya lo configuro no recibe
     * sesion, sino el desafio para escribir su codigo; si no, una sesion que solo sirve para configurarlo. Los
     * administradores de negocio y los clientes reciben la sesion con la contraseña.
     *
     * @return array{0: User, 1: ?string, 2: ?array{desafio: string, vence_en: int}}  La cuenta, su token (o null) y el desafio (o null).
     *
     * @throws AccessBlockedException
     */
    public function login(array $payload): array
    {
        // Tras varios fallos con ese correo o desde esa IP, primero el captcha y despues la contraseña.
        LoginCaptcha::ensureSolved($payload['correo'], request()->ip(), $payload['captcha'] ?? null);

        if (! Auth::attempt(['correo' => $payload['correo'], 'password' => $payload['password']])) {
            LoginCaptcha::recordFailure($payload['correo'], request()->ip());

            throw ValidationException::withMessages([
                'correo' => ['Credenciales inválidas.'],
            ]);
        }

        LoginCaptcha::clear($payload['correo']);

        /** @var User $user */
        $user = Auth::user();
        $app = $payload['app'];
        $this->ensureCanEnter($user, $app);

        if ($app === self::APP_PANEL && $user->requiresTwoFactor()) {
            if ($user->hasTwoFactorEnabled()) {
                return [$user, null, $this->twoFactor->challengeFor($user)];
            }

            $token = $user->createToken($app, [TwoFactorService::SETUP_ABILITY])->plainTextToken;
            $this->securityNotices->loginSucceeded($user);

            return [$user->load(['role', 'legalAcceptances']), $token, null];
        }

        $token = $user->createToken($app)->plainTextToken;

        // Aviso por correo si entra desde un dispositivo que la cuenta no habia usado.
        $this->securityNotices->loginSucceeded($user);

        return [$user->load(['role', 'legalAcceptances']), $token, null];
    }

    /**
     * Segundo paso del inicio de sesion del panel: el codigo de la app de autenticacion (o uno de respaldo).
     *
     * @return array{0: User, 1: string}
     *
     * @throws AccessBlockedException
     */
    public function completeTwoFactorLogin(array $payload): array
    {
        $user = $this->twoFactor->completeLogin($payload['desafio'], $payload['codigo'] ?? null, $payload['codigo_respaldo'] ?? null);

        // Pudo cambiar algo entre la contraseña y el codigo (la cuenta se desactivo, el negocio se suspendio...).
        $this->ensureCanEnter($user, self::APP_PANEL);

        $token = $user->createToken(self::APP_PANEL)->plainTextToken;
        $this->securityNotices->loginSucceeded($user);

        return [$user->load(['role', 'legalAcceptances']), $token];
    }

    /**
     * @throws AccessBlockedException
     */
    private function ensureCanEnter(User $user, string $app): void
    {
        if (! $user->isActive()) {
            throw new AccessBlockedException('Usuario inactivo.', $user);
        }

        if (! $user->hasRole(...self::APP_ROLES[$app])) {
            throw ValidationException::withMessages([
                'correo' => [self::WRONG_APP_MESSAGES[$app]],
            ]);
        }

        // Los administradores de un negocio suspendido o dado de baja no entran al panel.
        $blocked = $user->businessAccessBlockedMessage();
        if ($blocked !== null) {
            throw new AccessBlockedException($blocked, $user);
        }
    }
}
