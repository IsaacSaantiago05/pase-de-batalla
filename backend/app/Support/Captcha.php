<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Validator;
use RuntimeException;

/**
 * Comprueba que quien se registra o pide recuperar su contraseña no es un robot, sin servicios de terceros.
 *
 * Es una "prueba de trabajo": el servidor elige un numero al azar y entrega el SHA-256 de `sal + numero`;
 * la app prueba numeros desde 0 hasta dar con el (packages/shared/src/captcha.ts). A una persona le cuesta un
 * segundo una vez; a quien quiere crear miles de cuentas le cuesta ese calculo miles de veces, ademas de los
 * limites de intentos. No detiene a un atacante muy dedicado: es una barrera contra los bots comunes.
 *
 * El reto va firmado con la llave de la aplicacion (no se puede inventar uno facil), vence a los
 * `captcha.ttl_minutes` minutos y cada reto sirve una sola vez. El servidor no guarda nada al entregarlo:
 * solo recuerda los ya usados, hasta que vencen.
 */
class Captcha
{
    public const FAILED = 'No pudimos comprobar que no eres un robot. Inténtalo de nuevo.';

    public const ALGORITHM = 'SHA-256';

    /**
     * Reto nuevo para la app.
     *
     * @return array{algoritmo: string, sal: string, reto: string, maximo: int, firma: string, vence_en: int}
     */
    public static function challenge(): array
    {
        $ttl = self::ttlSeconds();
        $max = max(1, (int) config('captcha.max_number'));
        // El vencimiento va dentro de la sal, que esta firmada: no se puede alargar.
        $salt = bin2hex(random_bytes(12)).'.'.(now()->getTimestamp() + $ttl);
        $challenge = hash('sha256', $salt.random_int(0, $max));

        return [
            'algoritmo' => self::ALGORITHM,
            'sal' => $salt,
            'reto' => $challenge,
            'maximo' => $max,
            'firma' => self::sign($salt, $challenge),
            'vence_en' => $ttl,
        ];
    }

    /**
     * Revisa la respuesta que manda la app (`sal`, `numero`, `reto` y `firma`) y la marca como usada.
     */
    public static function verify(mixed $answer): bool
    {
        if (! is_array($answer)) {
            return false;
        }

        $salt = $answer['sal'] ?? null;
        $challenge = $answer['reto'] ?? null;
        $signature = $answer['firma'] ?? null;
        $number = $answer['numero'] ?? null;

        if (! is_string($salt) || ! is_string($challenge) || ! is_string($signature) || strlen($salt) > 100) {
            return false;
        }

        $number = is_int($number) ? (string) $number : $number;
        if (! is_string($number) || preg_match('/^\d{1,10}$/', $number) !== 1) {
            return false;
        }

        if (! hash_equals(self::sign($salt, $challenge), $signature)) {
            return false;
        }

        $expiresAt = (int) substr($salt, (int) strrpos($salt, '.') + 1);
        if ($expiresAt < now()->getTimestamp()) {
            return false;
        }

        if (! hash_equals($challenge, hash('sha256', $salt.$number))) {
            return false;
        }

        // Cada reto sirve una vez: `add` no escribe si ya existe (y lo hace de forma atomica).
        return Cache::add('captcha:usado:'.$challenge, true, $expiresAt - now()->getTimestamp() + 60);
    }

    /**
     * Para el `after()` de un Form Request: el reto se revisa (y se gasta) solo si todo lo demas ya es valido,
     * asi un error en otro campo no obliga a resolver otro.
     */
    public static function validationHook(string $field = 'captcha'): callable
    {
        return function (Validator $validator) use ($field): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (! self::verify($validator->getData()[$field] ?? null)) {
                $validator->errors()->add($field, self::FAILED);
            }
        };
    }

    /**
     * Reglas y mensajes del campo para los Form Requests que lo piden.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(string $field = 'captcha'): array
    {
        return [$field => ['required', 'array']];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field = 'captcha'): array
    {
        return [$field.'.required' => self::FAILED, $field.'.array' => self::FAILED];
    }

    private static function ttlSeconds(): int
    {
        return max(1, (int) config('captcha.ttl_minutes')) * 60;
    }

    private static function sign(string $salt, string $challenge): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('Falta APP_KEY: no se pueden firmar los retos del captcha.');
        }

        return hash_hmac('sha256', 'captcha|'.$salt.'|'.$challenge, $key);
    }
}
