<?php

namespace App\Services;

use App\Models\EmailVerificationCode;
use App\Models\User;
use App\Notifications\EmailVerificationCodeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Verificacion del correo de las cuentas de cliente con un codigo de 6 digitos que llega por correo.
 *
 * Una cuenta sin verificar puede entrar, ganar puntos y subir de nivel; lo unico que no puede es canjear
 * recompensas (ver RedemptionService). El codigo vence, tiene un tope de intentos y solo vale para el correo
 * al que se envio.
 */
class EmailVerificationService
{
    // Minutos que dura un codigo.
    public const CODE_MINUTES = 15;

    // Intentos fallidos que aguanta un codigo antes de tener que pedir otro.
    public const MAX_ATTEMPTS = 5;

    // Segundos que hay que esperar para pedir otro codigo.
    public const RESEND_SECONDS = 60;

    public const REQUIRED_TO_REDEEM = 'Verifica tu correo para poder canjear recompensas.';

    public const NO_CODE_MESSAGE = 'Primero pide un código de verificación.';

    public const EXPIRED_MESSAGE = 'El código ya venció. Pide uno nuevo.';

    public const OTHER_EMAIL_MESSAGE = 'Ese código era para otro correo. Pide uno nuevo.';

    public const NO_ATTEMPTS_MESSAGE = 'Demasiados intentos con este código. Pide uno nuevo.';

    /**
     * Segundos que faltan para poder pedir otro codigo (0 si ya se puede).
     */
    public function secondsUntilResend(User $user): int
    {
        $sentAt = $user->emailVerificationCode()->value('enviado_en');

        if ($sentAt === null) {
            return 0;
        }

        $elapsed = now()->getTimestamp() - $sentAt->getTimestamp();

        return max(0, min(self::RESEND_SECONDS, self::RESEND_SECONDS - $elapsed));
    }

    /**
     * Genera un codigo nuevo (reemplaza al anterior) y lo manda al correo de la cuenta.
     * Si el correo no sale, el codigo se descarta para poder pedir otro sin esperar, y el error sigue su camino.
     */
    public function send(User $user): void
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $user->emailVerificationCode()->updateOrCreate([], [
            'correo' => $user->correo,
            'codigo' => Hash::make($code),
            'intentos' => 0,
            'enviado_en' => now(),
            'expira_en' => now()->addMinutes(self::CODE_MINUTES),
        ]);

        try {
            $user->notify((new EmailVerificationCodeNotification($code, self::CODE_MINUTES))->locale('es'));
        } catch (Throwable $exception) {
            $user->emailVerificationCode()->delete();

            throw $exception;
        }
    }

    /**
     * Igual que send(), pero sin interrumpir lo que se estaba haciendo (crear la cuenta, cambiar el correo):
     * si el correo no sale se registra el error y la persona puede pedir el codigo despues desde la app.
     */
    public function sendQuietly(User $user): bool
    {
        try {
            $this->send($user);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }

    /**
     * Comprueba el codigo. Si es correcto la cuenta queda verificada; si no, cuenta el intento y dice cuantos quedan.
     *
     * El intento fallido se guarda aunque la respuesta sea un error: por eso el error se lanza ya fuera de la
     * transaccion.
     */
    public function verify(User $user, #[\SensitiveParameter] string $code): User
    {
        if ($user->hasVerifiedEmail()) {
            return $user;
        }

        $failure = DB::transaction(function () use ($user, $code): ?string {
            $record = EmailVerificationCode::query()->where('usuario_id', $user->id)->lockForUpdate()->first();

            if ($record === null) {
                return self::NO_CODE_MESSAGE;
            }

            // El correo cambio despues de pedir el codigo: ese codigo ya no demuestra nada.
            if (mb_strtolower($record->correo) !== mb_strtolower((string) $user->correo)) {
                $record->delete();

                return self::OTHER_EMAIL_MESSAGE;
            }

            if ($record->expira_en->isPast()) {
                $record->delete();

                return self::EXPIRED_MESSAGE;
            }

            if ($record->intentos >= self::MAX_ATTEMPTS) {
                return self::NO_ATTEMPTS_MESSAGE;
            }

            if (! Hash::check($code, $record->codigo)) {
                $record->increment('intentos');

                return self::wrongCodeMessage(self::MAX_ATTEMPTS - $record->intentos);
            }

            $record->delete();
            $user->markEmailAsVerified();

            return null;
        });

        if ($failure !== null) {
            throw ValidationException::withMessages(['codigo' => [$failure]]);
        }

        return $user;
    }

    /**
     * El correo de la cuenta cambio: deja de estar verificado y el codigo que hubiera ya no sirve.
     */
    public function reset(User $user): void
    {
        $user->emailVerificationCode()->delete();
        $user->forceFill(['correo_verificado_en' => null])->save();
    }

    public static function wrongCodeMessage(int $remaining): string
    {
        if ($remaining <= 0) {
            return 'El código no es correcto y ya no quedan intentos. Pide uno nuevo.';
        }

        return 'El código no es correcto. '.($remaining === 1 ? 'Te queda 1 intento.' : "Te quedan $remaining intentos.");
    }
}
