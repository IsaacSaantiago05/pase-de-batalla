<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use App\Support\TooManyAttempts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
    }

    public function test_register_success(): void
    {
        $response = $this->postJson('/api/auth/register', $this->withCaptcha([
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-01',
            'nombre' => 'Ana Cliente',
            'correo' => 'ana@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]));

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.correo', 'ana@example.com');

        $this->assertDatabaseHas('usuarios', ['correo' => 'ana@example.com']);
    }

    public function test_login_success(): void
    {
        $this->postJson('/api/auth/register', $this->withCaptcha([
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-01',
            'nombre' => 'Luis Cliente',
            'correo' => 'luis@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]));

        $response = $this->postJson('/api/auth/login', [
            'correo' => 'luis@example.com',
            'password' => 'Password123!',
            'app' => 'cliente',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_register_rejects_weak_password(): void
    {
        // Varios intentos seguidos: se quita el limite de 3 registros por minuto solo en esta prueba.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        // Cada requisito que falta se explica en español.
        $cases = [
            'corta1!' => 'La contraseña debe tener al menos 8 caracteres.',
            'sinmayuscula1!' => 'La contraseña debe tener al menos una letra mayúscula y una minúscula.',
            'SINMINUSCULA1!' => 'La contraseña debe tener al menos una letra mayúscula y una minúscula.',
            'SinNumero!' => 'La contraseña debe tener al menos un número.',
            'SinSimbolo123' => 'La contraseña debe tener al menos un símbolo (por ejemplo ! @ # $).',
        ];

        foreach ($cases as $password => $message) {
            $errors = $this->postJson('/api/auth/register', $this->withCaptcha([
                'acepta_terminos' => true,
                'terminos_version' => '2026-12-01',
                'nombre' => 'Debil',
                'correo' => 'debil@example.com',
                'password' => $password,
                'password_confirmation' => $password,
            ]))->assertStatus(422)->assertJsonValidationErrors(['password'])->json('errors.password');

            $this->assertContains($message, $errors, "Contraseña probada: $password");
        }

        $this->assertDatabaseMissing('usuarios', ['correo' => 'debil@example.com']);
    }

    public function test_login_invalid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'correo' => 'missing@example.com',
            'password' => 'BadPassword',
            'app' => 'cliente',
        ]);

        $response->assertStatus(422);
    }

    public function test_cannot_access_me_without_authentication(): void
    {
        $response = $this->getJson('/api/auth/me');

        $response->assertStatus(401);
    }

    public function test_reset_password_success(): void
    {
        $this->postJson('/api/auth/register', $this->withCaptcha([
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-01',
            'nombre' => 'Reset User',
            'correo' => 'reset.user@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]));

        $user = User::query()->where('correo', 'reset.user@example.com')->firstOrFail();
        $token = Password::broker()->createToken($user);

        $resetResponse = $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'correo' => 'reset.user@example.com',
            'password' => 'Password456!',
            'password_confirmation' => 'Password456!',
        ]);

        $resetResponse
            ->assertOk()
            ->assertJsonPath('success', true);

        $loginResponse = $this->postJson('/api/auth/login', [
            'correo' => 'reset.user@example.com',
            'password' => 'Password456!',
            'app' => 'cliente',
        ]);

        $loginResponse->assertOk();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->postJson('/api/auth/login', [
                'correo' => 'throttle@example.com',
                'password' => 'WrongPassword',
                'app' => 'cliente',
            ]);

            $response->assertStatus(422);
        }

        $limitedResponse = $this->postJson('/api/auth/login', [
            'correo' => 'throttle@example.com',
            'password' => 'WrongPassword',
            'app' => 'cliente',
        ]);

        // El aviso sale en español, con lo que falta para volver a intentarlo.
        $limitedResponse
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertHeader('Retry-After');
        $this->assertMatchesRegularExpression(
            // Si los intentos tardaron menos de un segundo, la espera es de 60 segundos exactos y se escribe "1 minuto".
            '/^Demasiados intentos seguidos\. Espera (\d+ segundos?|1 minuto) y vuelve a intentarlo\.$/',
            $limitedResponse->json('message'),
        );
    }

    public function test_too_many_attempts_message_says_how_long_to_wait(): void
    {
        $this->assertSame('Demasiados intentos seguidos. Espera 1 segundo y vuelve a intentarlo.', TooManyAttempts::message(1));
        $this->assertSame('Demasiados intentos seguidos. Espera 42 segundos y vuelve a intentarlo.', TooManyAttempts::message(42));
        $this->assertSame('Demasiados intentos seguidos. Espera 1 minuto y vuelve a intentarlo.', TooManyAttempts::message(60));
        $this->assertSame('Demasiados intentos seguidos. Espera 3 minutos y vuelve a intentarlo.', TooManyAttempts::message(125));
    }
}
