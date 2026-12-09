<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\NewLoginNotification;
use App\Notifications\PasswordChangedNotification;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Avisos por correo: inicio de sesion desde un dispositivo nuevo, cambio de contraseña y cambio de correo.
 */
class SecurityNoticeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Original-Segura9!';

    private const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private const CHROME_WINDOWS_UPDATED = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/132.0.6834.83 Safari/537.36';

    private const SAFARI_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    private Role $clientRole;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->clientRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->client = User::query()->create([
            'nombre' => 'Ana Cliente',
            'correo' => 'ana.lopez@example.com',
            'password' => self::PASSWORD,
            'rol_id' => $this->clientRole->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    public function test_only_a_login_from_a_new_device_sends_a_notice(): void
    {
        // El primer dispositivo de la cuenta es el punto de partida: no se avisa.
        $this->loginFrom(self::CHROME_WINDOWS)->assertOk();
        Notification::assertNothingSent();

        // El mismo navegador, aunque se haya actualizado, tampoco.
        $this->loginFrom(self::CHROME_WINDOWS)->assertOk();
        $this->loginFrom(self::CHROME_WINDOWS_UPDATED)->assertOk();
        Notification::assertNothingSent();

        // Un dispositivo nuevo, si.
        $this->loginFrom(self::SAFARI_IPHONE, '203.0.113.50')->assertOk();
        Notification::assertSentTo($this->client, NewLoginNotification::class, function (NewLoginNotification $notice): bool {
            return $notice->device === 'Safari en iPhone o iPad' && $notice->ip === '203.0.113.50';
        });

        // Y solo la primera vez.
        $this->loginFrom(self::SAFARI_IPHONE)->assertOk();
        Notification::assertSentToTimes($this->client, NewLoginNotification::class, 1);

        $this->assertSame(2, DB::table('dispositivos_sesion')->where('usuario_id', $this->client->id)->count());
    }

    public function test_the_device_used_to_register_is_already_known(): void
    {
        $this->withHeader('User-Agent', self::CHROME_WINDOWS)->postJson('/api/auth/register', $this->withCaptcha([
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-01',
            'nombre' => 'Beto Nuevo',
            'correo' => 'beto@example.com',
            'password' => 'Nueva-Segura9!',
            'password_confirmation' => 'Nueva-Segura9!',
        ]))->assertCreated();

        $this->withHeader('User-Agent', self::SAFARI_IPHONE)->postJson('/api/auth/login', [
            'correo' => 'beto@example.com',
            'password' => 'Nueva-Segura9!',
            'app' => 'cliente',
        ])->assertOk();

        $beto = User::query()->where('correo', 'beto@example.com')->firstOrFail();
        Notification::assertSentTo($beto, NewLoginNotification::class);
    }

    public function test_changing_the_password_from_the_profile_sends_a_notice(): void
    {
        Sanctum::actingAs($this->client);

        $this->putJson('/api/profile', [
            'password' => 'Nueva-Segura9!',
            'password_confirmation' => 'Nueva-Segura9!',
            'password_actual' => self::PASSWORD,
        ])->assertOk();

        Notification::assertSentTo($this->client, PasswordChangedNotification::class, fn (PasswordChangedNotification $notice): bool => ! $notice->byAdministrator);
    }

    public function test_changing_the_email_notifies_the_previous_address(): void
    {
        Sanctum::actingAs($this->client);

        $this->putJson('/api/profile', [
            'correo' => 'ana.nueva@example.com',
            'password_actual' => self::PASSWORD,
        ])->assertOk();

        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChangedNotification::class,
            function (EmailChangedNotification $notice, array $channels, AnonymousNotifiable $notifiable): bool {
                return $notifiable->routes['mail'] === 'ana.lopez@example.com'
                    && $notice->maskedNewEmail === 'an***@example.com'
                    && ! $notice->byAdministrator;
            },
        );
        Notification::assertNotSentTo($this->client, PasswordChangedNotification::class);
    }

    public function test_resetting_the_password_sends_a_notice(): void
    {
        $token = Password::createToken($this->client);

        $this->postJson('/api/auth/reset-password', [
            'correo' => $this->client->correo,
            'token' => $token,
            'password' => 'Nueva-Segura9!',
            'password_confirmation' => 'Nueva-Segura9!',
        ])->assertOk();

        Notification::assertSentTo($this->client, PasswordChangedNotification::class);
    }

    public function test_changes_made_by_the_general_administrator_say_so(): void
    {
        $general = User::query()->create([
            'nombre' => 'Admin General',
            'correo' => 'general@example.com',
            'password' => self::PASSWORD,
            'rol_id' => Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true])->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
        Sanctum::actingAs($general);

        $this->putJson("/api/users/{$this->client->id}", [
            'correo' => 'ana.corregido@example.com',
            'password' => 'Nueva-Segura9!',
            'password_confirmation' => 'Nueva-Segura9!',
        ])->assertOk();

        Notification::assertSentTo($this->client->fresh(), PasswordChangedNotification::class, fn (PasswordChangedNotification $notice): bool => $notice->byAdministrator);
        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChangedNotification::class,
            fn (EmailChangedNotification $notice, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ana.lopez@example.com' && $notice->byAdministrator,
        );
    }

    public function test_deleting_the_account_forgets_its_devices(): void
    {
        $this->loginFrom(self::CHROME_WINDOWS)->assertOk();
        $this->assertSame(1, DB::table('dispositivos_sesion')->where('usuario_id', $this->client->id)->count());

        app(AccountDeletionService::class)->delete($this->client);

        $this->assertSame(0, DB::table('dispositivos_sesion')->where('usuario_id', $this->client->id)->count());
    }

    private function loginFrom(string $userAgent, string $ip = '198.51.100.7'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeader('User-Agent', $userAgent)
            ->postJson('/api/auth/login', ['correo' => $this->client->correo, 'password' => self::PASSWORD, 'app' => 'cliente']);
    }
}
