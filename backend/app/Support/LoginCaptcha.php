<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Captcha del inicio de sesion despues de varios intentos fallidos (App\Support\Captcha, el mismo del registro).
 *
 * Se cuentan las contraseñas equivocadas por correo y por IP durante una hora, exista o no la cuenta: asi la
 * respuesta no revela que correos estan registrados. Desde el fallo numero FAILURES_BEFORE_CAPTCHA, el inicio de
 * sesion (y la apelacion, que tambien revisa la contraseña) exige el captcha ANTES de comprobar la contraseña, asi
 * un programa no puede seguir probando contraseñas sin pagar el calculo de cada reto. Las apps lo resuelven solas
 * y repiten el envio: la persona solo nota una espera corta.
 *
 * Al entrar con la contraseña correcta se borran los fallos de ese correo.
 */
final class LoginCaptcha
{
    public const FAILURES_BEFORE_CAPTCHA = 3;

    public const FAILURES_WINDOW_SECONDS = 3600;

    /**
     * Si ya hace falta el captcha y no viene uno valido, responde 422 con `errors.captcha` sin revisar la contraseña.
     *
     * @throws ValidationException
     */
    public static function ensureSolved(string $email, ?string $ip, mixed $answer): void
    {
        if (self::required($email, $ip) && ! Captcha::verify($answer)) {
            throw ValidationException::withMessages(['captcha' => [Captcha::FAILED]]);
        }
    }

    public static function required(string $email, ?string $ip): bool
    {
        if (RateLimiter::attempts(self::emailKey($email)) >= self::FAILURES_BEFORE_CAPTCHA) {
            return true;
        }

        return $ip !== null && RateLimiter::attempts(self::ipKey($ip)) >= self::FAILURES_BEFORE_CAPTCHA;
    }

    public static function recordFailure(string $email, ?string $ip): void
    {
        RateLimiter::hit(self::emailKey($email), self::FAILURES_WINDOW_SECONDS);

        if ($ip !== null) {
            RateLimiter::hit(self::ipKey($ip), self::FAILURES_WINDOW_SECONDS);
        }
    }

    public static function clear(string $email): void
    {
        RateLimiter::clear(self::emailKey($email));
    }

    private static function emailKey(string $email): string
    {
        return 'login-fallos:correo:'.mb_strtolower(trim($email));
    }

    private static function ipKey(string $ip): string
    {
        return 'login-fallos:ip:'.$ip;
    }
}
