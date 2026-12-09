<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Support\Captcha;
use App\Support\LoginCaptcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Despues de varios intentos fallidos el inicio de sesion pide el captcha, y lo revisa antes que la contraseña.
 */
class LoginCaptchaTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correcta-Segura9!';

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        User::query()->create([
            'nombre' => 'Cliente',
            'correo' => 'cliente.captcha@example.com',
            'password' => self::PASSWORD,
            'rol_id' => $role->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    public function test_after_three_failures_the_captcha_is_checked_before_the_password(): void
    {
        $this->failTimes(LoginCaptcha::FAILURES_BEFORE_CAPTCHA, 'cliente.captcha@example.com', '198.51.100.1');

        // Con la contraseña correcta pero sin captcha no entra: ni siquiera se revisa la contraseña.
        $this->login('cliente.captcha@example.com', self::PASSWORD, '198.51.100.1')
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED)
            ->assertJsonMissingPath('errors.correo');

        // Un captcha inventado tampoco sirve.
        $this->login('cliente.captcha@example.com', self::PASSWORD, '198.51.100.1', ['sal' => 'x', 'numero' => 1, 'reto' => 'y', 'firma' => 'z'])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        // Con el captcha resuelto, entra. Desde otra IP, para no llegar al limite de 5 intentos por minuto de esta;
        // el captcha se sigue pidiendo porque los fallos se cuentan por correo.
        $this->login('cliente.captcha@example.com', self::PASSWORD, '198.51.100.3')
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);
        $this->login('cliente.captcha@example.com', self::PASSWORD, '198.51.100.3', $this->solvedCaptcha())
            ->assertOk()
            ->assertJsonStructure(['data' => ['token']]);

        // Entrar borra los fallos de ese correo: desde otra IP ya no se pide.
        $this->login('cliente.captcha@example.com', self::PASSWORD, '198.51.100.2')->assertOk();
    }

    public function test_fewer_failures_do_not_ask_for_the_captcha(): void
    {
        $this->failTimes(LoginCaptcha::FAILURES_BEFORE_CAPTCHA - 1, 'cliente.captcha@example.com', '198.51.100.1');

        $this->login('cliente.captcha@example.com', self::PASSWORD, '198.51.100.1')->assertOk();
    }

    public function test_an_email_that_does_not_exist_gets_the_same_answer(): void
    {
        $this->failTimes(LoginCaptcha::FAILURES_BEFORE_CAPTCHA, 'cliente.captcha@example.com', '198.51.100.1');
        $this->failTimes(LoginCaptcha::FAILURES_BEFORE_CAPTCHA, 'no.existe@example.com', '198.51.100.2');

        $existing = $this->login('cliente.captcha@example.com', 'Otra-Clave1!', '198.51.100.1')->assertStatus(422);
        $missing = $this->login('no.existe@example.com', 'Otra-Clave1!', '198.51.100.2')->assertStatus(422);

        $this->assertSame($existing->json(), $missing->json());
    }

    public function test_failures_from_one_ip_against_several_emails_also_ask_for_the_captcha(): void
    {
        foreach (['uno@example.com', 'dos@example.com', 'tres@example.com'] as $correo) {
            $this->failTimes(1, $correo, '203.0.113.9');
        }

        // Un correo que no se habia probado, desde esa IP: pide el captcha.
        $this->login('cliente.captcha@example.com', self::PASSWORD, '203.0.113.9')
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        // Desde otra IP, no.
        $this->login('cliente.captcha@example.com', self::PASSWORD, '203.0.113.10')->assertOk();
    }

    public function test_appeals_share_the_failures_and_also_ask_for_the_captcha(): void
    {
        $this->failTimes(LoginCaptcha::FAILURES_BEFORE_CAPTCHA, 'cliente.captcha@example.com', '198.51.100.1');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->postJson('/api/auth/appeals', [
            'correo' => 'cliente.captcha@example.com',
            'password' => self::PASSWORD,
            'mensaje' => 'Pido que revisen mi cuenta por favor, creo que es un error.',
        ])->assertStatus(422)->assertJsonPath('errors.captcha.0', Captcha::FAILED);
    }

    private function failTimes(int $times, string $correo, string $ip): void
    {
        for ($attempt = 1; $attempt <= $times; $attempt++) {
            $this->login($correo, 'Contrasena-Mala1!', $ip)
                ->assertStatus(422)
                ->assertJsonPath('errors.correo.0', 'Credenciales inválidas.');
        }
    }

    /**
     * @param  array<string, mixed>|null  $captcha
     */
    private function login(string $correo, string $password, string $ip, ?array $captcha = null): TestResponse
    {
        $payload = ['correo' => $correo, 'password' => $password, 'app' => 'cliente'];
        if ($captcha !== null) {
            $payload['captcha'] = $captcha;
        }

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/login', $payload);
    }
}
