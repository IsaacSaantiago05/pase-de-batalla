<?php

namespace App\Support;

/**
 * Mensaje en español para quien pasa un limite de intentos (inicio de sesion, registro, recuperar contrasena,
 * canjes, QR...). El de Laravel ("Too Many Attempts.") viene en ingles. Lo usa bootstrap/app.php.
 */
class TooManyAttempts
{
    public static function message(int $seconds): string
    {
        return 'Demasiados intentos seguidos. Espera '.self::wait($seconds).' y vuelve a intentarlo.';
    }

    // Cuanto falta para poder intentarlo de nuevo, en segundos o en minutos.
    private static function wait(int $seconds): string
    {
        $seconds = max(1, $seconds);

        if ($seconds < 60) {
            return $seconds === 1 ? '1 segundo' : "$seconds segundos";
        }

        $minutes = (int) ceil($seconds / 60);

        return $minutes === 1 ? '1 minuto' : "$minutes minutos";
    }
}
