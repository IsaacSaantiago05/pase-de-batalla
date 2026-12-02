<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use App\Support\Captcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Captcha propio (prueba de trabajo) en el registro y en "Olvide mi contraseña".
 */
class CaptchaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
    }

    public function test_the_challenge_is_signed_short_lived_and_not_cached(): void
    {
        $response = $this->getJson('/api/auth/captcha')->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $data = $response->json('data');
        $this->assertSame('SHA-256', $data['algoritmo']);
        $this->assertSame((int) config('captcha.max_number'), $data['maximo']);
        $this->assertSame(20 * 60, $data['vence_en']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $data['reto']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $data['firma']);

        // Cada reto es distinto.
        $this->assertNotSame($data['reto'], $this->getJson('/api/auth/captcha')->json('data.reto'));
    }

    public function test_register_needs_a_solved_challenge(): void
    {
        $this->postJson('/api/auth/register', $this->registration())
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        $wrong = $this->solvedCaptcha();
        $wrong['numero']++;
        $this->postJson('/api/auth/register', [...$this->registration(), 'captcha' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        $this->assertDatabaseMissing('usuarios', ['correo' => 'nueva@example.com']);

        $this->postJson('/api/auth/register', $this->withCaptcha($this->registration()))->assertCreated();
    }

    public function test_a_challenge_made_up_by_the_client_is_rejected(): void
    {
        // Un reto inventado con un numero facil de encontrar: no lleva la firma del servidor.
        $salt = 'inventada.'.(time() + 600);
        $forged = ['sal' => $salt, 'numero' => 0, 'reto' => hash('sha256', $salt.'0'), 'firma' => str_repeat('a', 64)];

        $this->postJson('/api/auth/register', [...$this->registration(), 'captcha' => $forged])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        // Tampoco sirve alargar el vencimiento de un reto real: la sal va firmada.
        $real = $this->solvedCaptcha();
        $longer = preg_replace('/\.\d+$/', '.'.(time() + 999999), $real['sal']);
        $this->postJson('/api/auth/register', [...$this->registration(), 'captcha' => [...$real, 'sal' => $longer]])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        $this->assertDatabaseMissing('usuarios', ['correo' => 'nueva@example.com']);
    }

    public function test_a_challenge_expires(): void
    {
        $captcha = $this->solvedCaptcha();

        $this->travel(21)->minutes();

        $this->postJson('/api/auth/register', [...$this->registration(), 'captcha' => $captcha])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);
    }

    public function test_each_challenge_works_only_once(): void
    {
        $this->makeClient('ana@example.com');
        $captcha = $this->solvedCaptcha();

        $this->postJson('/api/auth/forgot-password', ['correo' => 'ana@example.com', 'captcha' => $captcha])->assertOk();
        $this->postJson('/api/auth/forgot-password', ['correo' => 'ana@example.com', 'captcha' => $captcha])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        // Tampoco sirve despues en el registro.
        $this->postJson('/api/auth/register', [...$this->registration(), 'captcha' => $captcha])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);
    }

    public function test_an_error_in_another_field_does_not_use_up_the_challenge(): void
    {
        $captcha = $this->solvedCaptcha();

        $this->postJson('/api/auth/register', [...$this->registration(), 'correo' => 'no-es-correo', 'captcha' => $captcha])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['correo'])
            ->assertJsonMissingValidationErrors(['captcha']);

        $this->postJson('/api/auth/register', [...$this->registration(), 'captcha' => $captcha])->assertCreated();
    }

    public function test_forgot_password_without_the_challenge_sends_nothing(): void
    {
        $this->makeClient('ana@example.com');

        $this->postJson('/api/auth/forgot-password', ['correo' => 'ana@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', Captcha::FAILED);

        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_challenges_are_limited_per_ip(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/auth/captcha')->assertOk();
        }

        $this->getJson('/api/auth/captcha')->assertStatus(429);
    }

    private function registration(): array
    {
        return [
            'nombre' => 'Cuenta Nueva',
            'correo' => 'nueva@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-03',
        ];
    }

    private function makeClient(string $email): User
    {
        return User::query()->create([
            'nombre' => 'Ana', 'correo' => $email, 'password' => 'Password123!',
            'rol_id' => Role::query()->where('nombre', 'CLIENTE')->value('id'), 'estado' => true, 'fecha_registro' => now(),
        ]);
    }
}
