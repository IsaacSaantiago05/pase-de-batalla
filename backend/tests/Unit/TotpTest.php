<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    // Clave de los vectores de prueba del RFC 6238 (apendice B, SHA-1): "12345678901234567890".
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_codes_match_the_rfc_6238_test_vectors(): void
    {
        // El RFC da 8 digitos; los 6 de la app son los ultimos 6 del mismo numero.
        $vectors = [
            59 => '287082',
            1111111109 => '081804',
            1111111111 => '050471',
            1234567890 => '005924',
            2000000000 => '279037',
            20000000000 => '353130',
        ];

        foreach ($vectors as $time => $code) {
            $this->assertSame($code, Totp::codeAt(self::RFC_SECRET, Totp::step($time)), "Hora $time");
        }
    }

    public function test_base32_round_trip(): void
    {
        $this->assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));
        // Como la muestran algunas apps: en minusculas y en grupos.
        $this->assertSame('12345678901234567890', Totp::base32Decode('gezd gnbv gy3t qojq gezd gnbv gy3t qojq'));

        $secret = Totp::generateSecret();
        $this->assertSame(32, strlen($secret));
        $this->assertSame(20, strlen(Totp::base32Decode($secret)));
    }

    public function test_a_small_clock_difference_is_accepted_but_not_more(): void
    {
        $now = 1_800_000_000;
        $step = Totp::step($now);

        $this->assertSame($step, Totp::match(self::RFC_SECRET, Totp::codeAt(self::RFC_SECRET, $step), $now));
        $this->assertSame($step - 1, Totp::match(self::RFC_SECRET, Totp::codeAt(self::RFC_SECRET, $step - 1), $now));
        $this->assertSame($step + 1, Totp::match(self::RFC_SECRET, Totp::codeAt(self::RFC_SECRET, $step + 1), $now));
        $this->assertNull(Totp::match(self::RFC_SECRET, Totp::codeAt(self::RFC_SECRET, $step - 2), $now));
        $this->assertNull(Totp::match(self::RFC_SECRET, Totp::codeAt(self::RFC_SECRET, $step + 2), $now));
    }

    public function test_a_code_already_used_does_not_work_again(): void
    {
        $now = 1_800_000_000;
        $step = Totp::step($now);
        $code = Totp::codeAt(self::RFC_SECRET, $step);

        $this->assertNull(Totp::match(self::RFC_SECRET, $code, $now, $step));
        // Uno anterior al ultimo usado tampoco.
        $this->assertNull(Totp::match(self::RFC_SECRET, Totp::codeAt(self::RFC_SECRET, $step - 1), $now, $step));
    }

    public function test_only_six_digits_are_accepted(): void
    {
        $this->assertNull(Totp::match(self::RFC_SECRET, '12345', 59));
        $this->assertNull(Totp::match(self::RFC_SECRET, '1234567', 59));
        $this->assertNull(Totp::match(self::RFC_SECRET, '28708a', 59));
    }

    public function test_the_uri_for_the_qr_code(): void
    {
        $uri = Totp::uri(self::RFC_SECRET, 'ana@example.com', 'Pase de Batalla');

        $this->assertSame(
            'otpauth://totp/Pase%20de%20Batalla:ana%40example.com?secret='.self::RFC_SECRET.'&issuer=Pase%20de%20Batalla&algorithm=SHA1&digits=6&period=30',
            $uri,
        );
    }
}
