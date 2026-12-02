<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Codigos de 6 digitos que cambian cada 30 segundos (TOTP, RFC 6238), los que muestran Google Authenticator,
 * Microsoft Authenticator y apps parecidas. Se usan en el segundo factor del panel (TwoFactorService).
 *
 * La clave se comparte una sola vez, al configurarlo (codigo QR o texto en Base32). Despues el telefono y el
 * servidor calculan el mismo codigo por su cuenta a partir de la hora: no hace falta internet en el telefono.
 */
class Totp
{
    public const DIGITS = 6;

    public const PERIOD = 30;

    // Se acepta el codigo anterior y el siguiente: el reloj del telefono puede ir unos segundos adelantado o atrasado.
    public const WINDOW = 1;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    // 160 bits, lo que recomienda el RFC 4226 para HMAC-SHA1.
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function step(int $timestamp): int
    {
        return intdiv($timestamp, self::PERIOD);
    }

    public static function codeAt(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Paso de tiempo del codigo si es valido ahora, o null. Un codigo de un paso igual o anterior a `$lastStep`
     * (el ultimo que ya se uso) no vale: asi un codigo visto por alguien mas no se puede volver a usar.
     */
    public static function match(string $secret, string $code, int $timestamp, ?int $lastStep = null): ?int
    {
        if (preg_match('/^\d{'.self::DIGITS.'}$/', $code) !== 1) {
            return null;
        }

        $current = self::step($timestamp);
        for ($step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++) {
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }

            if (hash_equals(self::codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Direccion `otpauth://` que se pone en el codigo QR para que la app agregue la cuenta.
     */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer).':'.rawurlencode($account);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }

        return $encoded;
    }

    public static function base32Decode(string $text): string
    {
        // Se aceptan minusculas, espacios y el relleno "=" con que algunas apps muestran la clave.
        $text = strtoupper(str_replace([' ', '='], '', $text));
        if ($text === '' || strspn($text, self::BASE32) !== strlen($text)) {
            throw new InvalidArgumentException('La clave no está en Base32.');
        }

        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin(strpos(self::BASE32, $char)), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr(bindec($chunk));
            }
        }

        return $bytes;
    }
}
