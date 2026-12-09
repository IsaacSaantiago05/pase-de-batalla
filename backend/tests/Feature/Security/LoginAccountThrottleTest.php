<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * El inicio de sesion tiene tambien un tope por cuenta, independiente de la IP: cambiar de direccion en cada
 * intento no da mas oportunidades de adivinar la contrasena de un mismo correo.
 */
class LoginAccountThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);

        User::query()->create([
            'nombre' => 'Cliente Objetivo',
            'correo' => 'objetivo@example.com',
            'password' => 'Password123!',
            'rol_id' => $role->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    public function test_the_same_email_is_blocked_after_ten_failed_attempts_from_different_ips(): void
    {
        $limit = AppServiceProvider::LOGIN_ATTEMPTS_PER_ACCOUNT_PER_HOUR;

        // Un intento por IP: ninguna llega a su propio limite (5 por correo y 20 en total por minuto). Se alternan
        // mayusculas para comprobar que el contador es del correo en minusculas.
        for ($attempt = 1; $attempt <= $limit; $attempt++) {
            $correo = $attempt % 2 === 0 ? 'OBJETIVO@example.com' : 'objetivo@example.com';

            $this->attemptFrom("198.51.100.{$attempt}", $correo)->assertStatus(422);
        }

        $blocked = $this->attemptFrom('198.51.100.'.($limit + 1), 'objetivo@example.com');

        // La misma respuesta que los demas limites: 429 con el aviso en español y el tiempo de espera.
        $blocked
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertHeader('Retry-After');
        $this->assertMatchesRegularExpression(
            '/^Demasiados intentos seguidos\. Espera \d+ minutos? y vuelve a intentarlo\.$/',
            $blocked->json('message'),
        );

        // Una cuenta que no existe se bloquea igual: la respuesta no revela si el correo esta registrado.
        for ($attempt = 1; $attempt <= $limit; $attempt++) {
            $this->attemptFrom("203.0.113.{$attempt}", 'no.existe@example.com')->assertStatus(422);
        }

        $unknown = $this->attemptFrom('203.0.113.'.($limit + 1), 'no.existe@example.com')->assertStatus(429);
        $this->assertSame($blocked->json(), $unknown->json());
    }

    public function test_a_different_email_is_not_blocked(): void
    {
        $limit = AppServiceProvider::LOGIN_ATTEMPTS_PER_ACCOUNT_PER_HOUR;

        for ($attempt = 1; $attempt <= $limit; $attempt++) {
            $this->attemptFrom("198.51.100.{$attempt}", 'objetivo@example.com')->assertStatus(422);
        }

        $this->attemptFrom('198.51.100.'.($limit + 1), 'objetivo@example.com')->assertStatus(429);

        // Otro correo, incluso desde una IP que ya se uso, sigue pudiendo intentarlo.
        $this->attemptFrom('198.51.100.1', 'otra.cuenta@example.com')
            ->assertStatus(422)
            ->assertJsonValidationErrors('correo');
    }

    private function attemptFrom(string $ip, string $correo): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/login', [
            'correo' => $correo,
            'password' => 'Contrasena-Incorrecta1!',
            'app' => 'cliente',
        ]);
    }
}
