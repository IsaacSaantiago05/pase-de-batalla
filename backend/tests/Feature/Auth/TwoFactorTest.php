<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\AuthController;
use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Verificacion en dos pasos obligatoria en el panel: la primera vez se configura (la sesion solo sirve para eso) y
 * despues cada inicio de sesion pide, ademas de la contraseña, el codigo de la app de autenticacion.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123';

    private Role $clientRole;
    private Role $businessAdminRole;
    private Role $generalRole;
    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clientRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->businessAdminRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->generalRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);
        $this->business = Business::query()->create(['nombre' => 'Cafetería', 'estado' => true, 'fecha_registro' => now()]);
    }

    public function test_the_first_panel_session_only_serves_to_set_it_up(): void
    {
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);

        $login = $this->login('negocio@example.com')
            ->assertOk()
            ->assertJsonPath('data.user.dos_factores_activo', false)
            ->assertJsonMissingPath('data.dos_factores');
        $token = $login->json('data.token');
        $this->assertSame([TwoFactorService::SETUP_ABILITY], $admin->tokens()->sole()->abilities);

        // Nada del panel responde con esa sesion...
        foreach (['/api/statistics', '/api/redemptions/business', '/api/notifications/summary'] as $path) {
            $this->as($token)->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('message', TwoFactorService::SETUP_REQUIRED)
                ->assertJsonPath('data.dos_factores_pendiente', true);
        }
        $this->as($token)->putJson('/api/profile', ['nombre' => 'Otro nombre'])->assertForbidden();

        // ...salvo ver la propia cuenta, configurarla y cerrar sesion.
        $this->as($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.dos_factores_activo', false);
        $this->as($token)->postJson('/api/auth/two-factor/setup')->assertOk();
        $this->as($token)->postJson('/api/auth/logout')->assertOk();
        $this->assertSame(0, $admin->tokens()->count());
    }

    public function test_setting_it_up_gives_a_full_session_and_recovery_codes(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $setupToken = $this->login('general@example.com')->json('data.token');

        $setup = $this->as($setupToken)->postJson('/api/auth/two-factor/setup')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $secret = $setup->json('data.secreto');
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertSame(Totp::uri($secret, 'general@example.com', 'Pase de Batalla'), $setup->json('data.uri'));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $setup->json('data.qr'));
        $this->assertStringContainsString('<svg', base64_decode(substr($setup->json('data.qr'), strlen('data:image/svg+xml;base64,'))));

        // La clave se guarda cifrada y no sale en ninguna respuesta de la cuenta.
        $stored = DB::table('usuarios')->where('id', $general->id)->value('dos_factores_secreto');
        $this->assertNotSame($secret, $stored);
        $this->assertStringNotContainsString($secret, $this->as($setupToken)->getJson('/api/auth/me')->getContent());

        // Un codigo equivocado no la activa.
        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => $this->wrongCode($secret)])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::WRONG_CODE);
        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CODE_REQUIRED);
        $this->assertFalse($general->fresh()->hasTwoFactorEnabled());

        $confirm = $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => $this->currentTotpCode($general)])
            ->assertOk()
            ->assertJsonPath('data.user.dos_factores_activo', true)
            ->assertHeader('Cache-Control', 'no-store, private');

        $codes = $confirm->json('data.codigos_respaldo');
        $this->assertCount(TwoFactorService::RECOVERY_CODES, $codes);
        $this->assertCount(TwoFactorService::RECOVERY_CODES, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $code);
        }
        // Se guardan solo sus huellas.
        $storedCodes = DB::table('usuarios')->where('id', $general->id)->value('dos_factores_codigos_respaldo');
        foreach ($codes as $code) {
            $this->assertStringNotContainsString(str_replace('-', '', $code), $storedCodes);
        }

        // La sesion de configurar se cierra y la nueva sirve para todo el panel.
        $this->as($setupToken)->getJson('/api/auth/me')->assertUnauthorized();
        $token = $confirm->json('data.token');
        $this->assertSame(['*'], PersonalAccessToken::findToken($token)->abilities);
        $this->as($token)->getJson('/api/statistics')->assertOk();

        // Ya no se puede volver a configurar encima.
        $this->as($token)->postJson('/api/auth/two-factor/setup')
            ->assertStatus(422)
            ->assertJsonPath('errors.dos_factores.0', TwoFactorService::ALREADY_ENABLED);
    }

    public function test_confirming_without_a_key_or_twice_is_rejected(): void
    {
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $setupToken = $this->login('negocio@example.com')->json('data.token');

        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::NOT_STARTED);

        // Pedir la clave otra vez la reemplaza: la de antes ya no sirve.
        $first = $this->as($setupToken)->postJson('/api/auth/two-factor/setup')->json('data.secreto');
        $second = $this->as($setupToken)->postJson('/api/auth/two-factor/setup')->json('data.secreto');
        $this->assertNotSame($first, $second);
        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => Totp::codeAt($first, Totp::step(now()->getTimestamp()))])
            ->assertStatus(422);
        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => $this->currentTotpCode($admin)])->assertOk();
    }

    public function test_once_active_the_password_alone_does_not_open_a_session(): void
    {
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $this->panelToken($admin, self::PASSWORD);
        $sessions = $admin->tokens()->count();

        $login = $this->login('negocio@example.com')
            ->assertOk()
            ->assertJsonPath('message', AuthController::TWO_FACTOR_CODE_MESSAGE)
            ->assertJsonPath('data.dos_factores.vence_en', TwoFactorService::CHALLENGE_MINUTES * 60)
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.user');
        $this->assertSame($sessions, $admin->tokens()->count());
        $challenge = $login->json('data.dos_factores.desafio');

        // Codigo equivocado: no entra, y el desafio sigue sirviendo.
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->wrongCode($admin->fresh()->dos_factores_secreto)])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::WRONG_CODE);
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CODE_REQUIRED);

        $code = $this->currentTotpCode($admin);
        $session = $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $code])
            ->assertOk()
            ->assertJsonPath('data.user.dos_factores_activo', true)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['*'], PersonalAccessToken::findToken($session->json('data.token'))->abilities);
        $this->forgetAuthentication();
        $this->as($session->json('data.token'))->getJson('/api/statistics')->assertOk();

        // El mismo desafio no abre otra sesion...
        $this->forgetAuthentication();
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($admin)])
            ->assertStatus(422)
            ->assertJsonPath('errors.desafio.0', TwoFactorService::EXPIRED);

        // ...ni el mismo codigo con otro desafio.
        $this->travelBack();
        $otherChallenge = $this->login('negocio@example.com')->json('data.dos_factores.desafio');
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $otherChallenge, 'codigo' => $code])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::WRONG_CODE);
    }

    public function test_each_recovery_code_works_once(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $setupToken = $this->login('general@example.com')->json('data.token');
        $this->as($setupToken)->postJson('/api/auth/two-factor/setup')->assertOk();
        $codes = $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => $this->currentTotpCode($general)])
            ->json('data.codigos_respaldo');

        // Se acepta como se escriba: en minusculas, sin guion o con espacios.
        $typed = strtolower(str_replace('-', ' ', $codes[2]));
        $this->forgetAuthentication();
        $challenge = $this->login('general@example.com')->json('data.dos_factores.desafio');
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo_respaldo' => $typed])->assertOk();
        $this->assertCount(TwoFactorService::RECOVERY_CODES - 1, $general->fresh()->dos_factores_codigos_respaldo);

        $this->forgetAuthentication();
        $challenge = $this->login('general@example.com')->json('data.dos_factores.desafio');
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo_respaldo' => $codes[2]])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo_respaldo.0', TwoFactorService::WRONG_RECOVERY_CODE);
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo_respaldo' => 'AAAA-AAAA'])->assertStatus(422);
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo_respaldo' => $codes[5]])->assertOk();
    }

    public function test_the_challenge_expires_and_cannot_be_forged(): void
    {
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $this->panelToken($admin, self::PASSWORD);
        $this->travelBack();

        $challenge = $this->login('negocio@example.com')->json('data.dos_factores.desafio');

        foreach (['no-es-un-desafio', substr($challenge, 0, -4).'AAAA'] as $forged) {
            $this->postJson('/api/auth/two-factor/login', ['desafio' => $forged, 'codigo' => '123456'])
                ->assertStatus(422)
                ->assertJsonPath('errors.desafio.0', TwoFactorService::EXPIRED);
        }

        $this->travel(TwoFactorService::CHALLENGE_MINUTES * 60 + 1)->seconds();
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($admin)])
            ->assertStatus(422)
            ->assertJsonPath('errors.desafio.0', TwoFactorService::EXPIRED);
    }

    public function test_too_many_wrong_codes_lock_the_account_for_an_hour(): void
    {
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $this->panelToken($admin, self::PASSWORD);
        $this->travelBack();
        $secret = $admin->fresh()->dos_factores_secreto;
        $challenge = $this->login('negocio@example.com')->json('data.dos_factores.desafio');

        // Desde IP distintas, para que el limite no sea el de cada IP sino el de la cuenta.
        for ($i = 1; $i <= TwoFactorService::MAX_FAILURES_PER_HOUR; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
                ->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->wrongCode($secret)])
                ->assertStatus(422);
        }

        // Ni con el codigo correcto.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($admin)])
            ->assertStatus(429)
            ->assertJsonPath('errors.codigo.0', fn (string $message): bool => str_starts_with($message, 'Demasiados intentos'));

        // Pasada la hora vuelve a poder (con un desafio nuevo: el anterior ya vencio).
        $this->travel(61)->minutes();
        $challenge = $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])->login('negocio@example.com')->json('data.dos_factores.desafio');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])
            ->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($admin)])
            ->assertOk();
    }

    public function test_an_account_blocked_between_the_password_and_the_code_does_not_get_in(): void
    {
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $this->panelToken($admin, self::PASSWORD);
        $challenge = $this->login('negocio@example.com')->json('data.dos_factores.desafio');

        $this->business->update(['estado' => false]);

        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($admin)])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tu negocio está suspendido. Comunícate con el administrador general.')
            ->assertJsonMissingPath('data.token');
    }

    public function test_the_general_admin_can_remove_another_administrators_two_factor(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $client = $this->makeUser($this->clientRole, 'cliente@example.com');
        $adminToken = $this->panelToken($admin, self::PASSWORD);
        $generalToken = $this->panelToken($general, self::PASSWORD);

        // El listado de administradores dice quien la tiene activa.
        $listed = collect($this->as($generalToken)->getJson('/api/admin/administrators')->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($listed[$admin->id]['dos_factores_activo']);

        // Un administrador de negocio no puede quitarsela a nadie.
        $this->as($adminToken)->deleteJson("/api/admin/administrators/{$general->id}/two-factor")->assertForbidden();

        $this->as($generalToken)->deleteJson("/api/admin/administrators/{$admin->id}/two-factor")
            ->assertOk()
            ->assertJsonPath('data.dos_factores_activo', false);
        $admin->refresh();
        $this->assertFalse($admin->hasTwoFactorEnabled());
        $this->assertNull($admin->dos_factores_secreto);
        $this->assertNull($admin->dos_factores_codigos_respaldo);
        // Sus sesiones se cierran y al volver a entrar la configura de nuevo.
        $this->assertSame(0, $admin->tokens()->count());
        $this->forgetAuthentication();
        $this->login('negocio@example.com')->assertOk()->assertJsonPath('data.user.dos_factores_activo', false)->assertJsonStructure(['data' => ['token']]);

        // La propia no, ni la de un cliente.
        $this->as($generalToken)->deleteJson("/api/admin/administrators/{$general->id}/two-factor")->assertStatus(422);
        $this->as($generalToken)->deleteJson("/api/admin/administrators/{$client->id}/two-factor")->assertNotFound();
        $this->assertTrue($general->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_console_command_removes_it(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $this->makeUser($this->clientRole, 'cliente@example.com');
        $this->panelToken($general, self::PASSWORD);

        $this->artisan('dos-factores:quitar', ['correo' => 'nadie@example.com'])->assertExitCode(1);
        $this->artisan('dos-factores:quitar', ['correo' => 'cliente@example.com'])->assertExitCode(1);
        $this->assertTrue($general->fresh()->hasTwoFactorEnabled());

        $this->artisan('dos-factores:quitar', ['correo' => ' General@Example.com '])->assertExitCode(0);
        $this->assertFalse($general->fresh()->hasTwoFactorEnabled());
        $this->assertSame(0, $general->tokens()->count());
    }

    public function test_client_accounts_are_not_affected(): void
    {
        $client = $this->makeUser($this->clientRole, 'cliente@example.com');

        $login = $this->postJson('/api/auth/login', ['correo' => 'cliente@example.com', 'password' => self::PASSWORD, 'app' => 'cliente'])
            ->assertOk()
            ->assertJsonMissingPath('data.user.dos_factores_activo')
            ->assertJsonMissingPath('data.dos_factores');
        $this->assertSame(['*'], $client->tokens()->sole()->abilities);

        $token = $login->json('data.token');
        $this->as($token)->getJson('/api/points/balance')->assertOk();
        $this->as($token)->postJson('/api/auth/two-factor/setup')->assertForbidden();
        $this->as($token)->postJson('/api/auth/two-factor/confirm', ['codigo' => '123456'])->assertForbidden();
    }

    private function makeUser(Role $role, string $email, ?int $businessId = null): User
    {
        return User::query()->create([
            'nombre' => 'Usuario',
            'correo' => $email,
            'password' => self::PASSWORD,
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'fecha_registro' => now(),
            'estado' => true,
        ]);
    }

    private function login(string $email): TestResponse
    {
        $this->forgetAuthentication();

        return $this->postJson('/api/auth/login', ['correo' => $email, 'password' => self::PASSWORD, 'app' => 'panel']);
    }

    private function as(string $token): static
    {
        $this->forgetAuthentication();

        return $this->withToken($token);
    }

    // Un codigo de 6 digitos que no es ninguno de los que la app aceptaria ahora.
    private function wrongCode(string $secret): string
    {
        $step = Totp::step(now()->getTimestamp());
        $valid = [Totp::codeAt($secret, $step - 1), Totp::codeAt($secret, $step), Totp::codeAt($secret, $step + 1)];

        for ($candidate = 0; ; $candidate++) {
            $code = str_pad((string) $candidate, 6, '0', STR_PAD_LEFT);
            if (! in_array($code, $valid, true)) {
                return $code;
            }
        }
    }
}
