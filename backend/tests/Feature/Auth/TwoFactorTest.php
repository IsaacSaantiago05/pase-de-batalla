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
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Verificacion en dos pasos obligatoria para el administrador general: la primera vez se configura (la sesion solo
 * sirve para eso) y despues cada inicio de sesion pide, ademas de la contraseña, el codigo de la app de autenticacion.
 * Los administradores de negocio entran al panel solo con la contraseña.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123';

    private const NOT_FOR_BUSINESS_ADMINS = 'Los administradores de negocio no usan la verificación en dos pasos.';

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

    public function test_business_admins_enter_the_panel_with_just_the_password(): void
    {
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);

        $login = $this->login('negocio@example.com')
            ->assertOk()
            ->assertJsonPath('message', 'Inicio de sesión correcto.')
            ->assertJsonMissingPath('data.dos_factores')
            ->assertJsonMissingPath('data.user.dos_factores_activo')
            ->assertJsonPath('data.user.rol', 'ADMINISTRADOR_NEGOCIO');
        $token = $login->json('data.token');
        $this->assertSame(['*'], $admin->tokens()->sole()->abilities);

        // La sesion sirve para todo su panel, desde el primer momento.
        $this->as($token)->getJson('/api/statistics')->assertOk();
        $this->as($token)->getJson('/api/redemptions/business')->assertOk();
        $this->as($token)->getJson('/api/auth/me')->assertOk()->assertJsonMissingPath('data.dos_factores_activo');

        // Y no tiene nada que configurar.
        $this->as($token)->getJson('/api/auth/two-factor')->assertForbidden();
        $this->as($token)->postJson('/api/auth/two-factor/setup')->assertForbidden();
        $this->as($token)->postJson('/api/auth/two-factor/confirm', ['codigo' => '123456'])->assertForbidden();
        $this->assertNull($admin->fresh()->dos_factores_secreto);
    }

    public function test_a_business_admin_with_leftover_two_factor_data_still_enters_with_the_password(): void
    {
        // Como quedaria una cuenta que la activo cuando era obligatoria para todo el panel (antes de la migracion).
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $admin->forceFill([
            'dos_factores_secreto' => Totp::generateSecret(),
            'dos_factores_activado_en' => now(),
            'dos_factores_codigos_respaldo' => [Hash::make('AAAABBBB')],
        ])->save();

        $this->login('negocio@example.com')->assertOk()->assertJsonMissingPath('data.dos_factores')->assertJsonStructure(['data' => ['token']]);

        // Un desafio suyo (de antes del cambio) ya no abre sesion.
        $challenge = app(TwoFactorService::class)->challengeFor($admin)['desafio'];
        $this->forgetAuthentication();
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo_respaldo' => 'AAAA-BBBB'])
            ->assertStatus(422)
            ->assertJsonPath('errors.desafio.0', TwoFactorService::EXPIRED);
    }

    public function test_the_first_general_admin_session_only_serves_to_set_it_up(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');

        $login = $this->login('general@example.com')
            ->assertOk()
            ->assertJsonPath('data.user.dos_factores_activo', false)
            ->assertJsonMissingPath('data.dos_factores');
        $token = $login->json('data.token');
        $this->assertSame([TwoFactorService::SETUP_ABILITY], $general->tokens()->sole()->abilities);

        // Nada del panel responde con esa sesion...
        foreach (['/api/statistics', '/api/admin/administrators', '/api/admin/appeals'] as $path) {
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
        $this->assertSame(0, $general->tokens()->count());
    }

    public function test_with_the_switch_off_the_general_admin_enters_with_just_the_password(): void
    {
        // ADMIN_TWO_FACTOR=false: solo para pruebas o demostraciones (scripts/presentacion.ps1).
        config(['auth.admin_two_factor' => false]);

        $withoutIt = $this->makeUser($this->generalRole, 'sin@example.com');
        $withIt = $this->makeUser($this->generalRole, 'con@example.com');
        $withIt->forceFill([
            'dos_factores_secreto' => Totp::generateSecret(),
            'dos_factores_activado_en' => now(),
            'dos_factores_codigos_respaldo' => [Hash::make('AAAABBBB')],
        ])->save();

        foreach (['sin@example.com' => $withoutIt, 'con@example.com' => $withIt] as $email => $general) {
            $login = $this->login($email)
                ->assertOk()
                ->assertJsonPath('message', 'Inicio de sesión correcto.')
                ->assertJsonMissingPath('data.dos_factores')
                ->assertJsonMissingPath('data.user.dos_factores_activo');
            $token = $login->json('data.token');
            $this->assertSame(['*'], $general->tokens()->sole()->abilities);

            $this->as($token)->getJson('/api/statistics')->assertOk();
            $this->as($token)->getJson('/api/auth/me')->assertOk()->assertJsonMissingPath('data.dos_factores_activo');
        }

        // Con el interruptor encendido (lo normal) la cuenta que ya la tenia vuelve a pedir el codigo.
        config(['auth.admin_two_factor' => true]);
        $this->login('con@example.com')->assertOk()->assertJsonStructure(['data' => ['dos_factores']])->assertJsonMissingPath('data.token');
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
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $setupToken = $this->login('general@example.com')->json('data.token');

        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::NOT_STARTED);

        // Pedir la clave otra vez la reemplaza: la de antes ya no sirve.
        $first = $this->as($setupToken)->postJson('/api/auth/two-factor/setup')->json('data.secreto');
        $second = $this->as($setupToken)->postJson('/api/auth/two-factor/setup')->json('data.secreto');
        $this->assertNotSame($first, $second);
        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => Totp::codeAt($first, Totp::step(now()->getTimestamp()))])
            ->assertStatus(422);
        $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => $this->currentTotpCode($general)])->assertOk();
    }

    public function test_once_active_the_password_alone_does_not_open_a_session(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $this->panelToken($general, self::PASSWORD);
        $sessions = $general->tokens()->count();

        $login = $this->login('general@example.com')
            ->assertOk()
            ->assertJsonPath('message', AuthController::TWO_FACTOR_CODE_MESSAGE)
            ->assertJsonPath('data.dos_factores.vence_en', TwoFactorService::CHALLENGE_MINUTES * 60)
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.user');
        $this->assertSame($sessions, $general->tokens()->count());
        $challenge = $login->json('data.dos_factores.desafio');

        // Codigo equivocado: no entra, y el desafio sigue sirviendo.
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->wrongCode($general->fresh()->dos_factores_secreto)])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::WRONG_CODE);
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CODE_REQUIRED);

        $code = $this->currentTotpCode($general);
        $session = $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $code])
            ->assertOk()
            ->assertJsonPath('data.user.dos_factores_activo', true)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['*'], PersonalAccessToken::findToken($session->json('data.token'))->abilities);
        $this->forgetAuthentication();
        $this->as($session->json('data.token'))->getJson('/api/statistics')->assertOk();

        // El mismo desafio no abre otra sesion...
        $this->forgetAuthentication();
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($general)])
            ->assertStatus(422)
            ->assertJsonPath('errors.desafio.0', TwoFactorService::EXPIRED);

        // ...ni el mismo codigo con otro desafio.
        $this->travelBack();
        $otherChallenge = $this->login('general@example.com')->json('data.dos_factores.desafio');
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
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $this->panelToken($general, self::PASSWORD);
        $this->travelBack();

        $challenge = $this->login('general@example.com')->json('data.dos_factores.desafio');

        foreach (['no-es-un-desafio', substr($challenge, 0, -4).'AAAA'] as $forged) {
            $this->postJson('/api/auth/two-factor/login', ['desafio' => $forged, 'codigo' => '123456'])
                ->assertStatus(422)
                ->assertJsonPath('errors.desafio.0', TwoFactorService::EXPIRED);
        }

        $this->travel(TwoFactorService::CHALLENGE_MINUTES * 60 + 1)->seconds();
        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($general)])
            ->assertStatus(422)
            ->assertJsonPath('errors.desafio.0', TwoFactorService::EXPIRED);
    }

    public function test_too_many_wrong_codes_lock_the_account_for_an_hour(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $this->panelToken($general, self::PASSWORD);
        $this->travelBack();
        $secret = $general->fresh()->dos_factores_secreto;
        $challenge = $this->login('general@example.com')->json('data.dos_factores.desafio');

        // Desde IP distintas, para que el limite no sea el de cada IP sino el de la cuenta.
        for ($i = 1; $i <= TwoFactorService::MAX_FAILURES_PER_HOUR; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
                ->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->wrongCode($secret)])
                ->assertStatus(422);
        }

        // Ni con el codigo correcto.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($general)])
            ->assertStatus(429)
            ->assertJsonPath('errors.codigo.0', fn (string $message): bool => str_starts_with($message, 'Demasiados intentos'));

        // Pasada la hora vuelve a poder (con un desafio nuevo: el anterior ya vencio).
        $this->travel(61)->minutes();
        $challenge = $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])->login('general@example.com')->json('data.dos_factores.desafio');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])
            ->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($general)])
            ->assertOk();
    }

    public function test_an_account_deactivated_between_the_password_and_the_code_does_not_get_in(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $this->panelToken($general, self::PASSWORD);
        $challenge = $this->login('general@example.com')->json('data.dos_factores.desafio');

        $general->update(['estado' => false]);

        $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, 'codigo' => $this->currentTotpCode($general)])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Usuario inactivo.')
            ->assertJsonMissingPath('data.token');
    }

    public function test_a_general_admin_can_remove_another_general_admins_two_factor(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $other = $this->makeUser($this->generalRole, 'otro.general@example.com');
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $client = $this->makeUser($this->clientRole, 'cliente@example.com');
        $adminToken = $this->panelToken($admin, self::PASSWORD);
        $generalToken = $this->panelToken($general, self::PASSWORD);
        $this->panelToken($other, self::PASSWORD);

        // El listado de administradores dice que generales la tienen activa; en los de negocio no aparece.
        $listed = collect($this->as($generalToken)->getJson('/api/admin/administrators')->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($listed[$other->id]['dos_factores_activo']);
        $this->assertArrayNotHasKey('dos_factores_activo', $listed[$admin->id]);

        // Un administrador de negocio no puede quitarsela a nadie.
        $this->as($adminToken)->deleteJson("/api/admin/administrators/{$other->id}/two-factor")->assertForbidden();

        $this->as($generalToken)->deleteJson("/api/admin/administrators/{$other->id}/two-factor")
            ->assertOk()
            ->assertJsonPath('data.dos_factores_activo', false);
        $other->refresh();
        $this->assertFalse($other->hasTwoFactorEnabled());
        $this->assertNull($other->dos_factores_secreto);
        $this->assertNull($other->dos_factores_codigos_respaldo);
        // Sus sesiones se cierran y al volver a entrar la configura de nuevo.
        $this->assertSame(0, $other->tokens()->count());
        $this->forgetAuthentication();
        $this->login('otro.general@example.com')->assertOk()->assertJsonPath('data.user.dos_factores_activo', false)->assertJsonStructure(['data' => ['token']]);

        // La propia no, ni la de un administrador de negocio (no la usa), ni la de un cliente.
        $this->as($generalToken)->deleteJson("/api/admin/administrators/{$general->id}/two-factor")->assertStatus(422);
        $this->as($generalToken)->deleteJson("/api/admin/administrators/{$admin->id}/two-factor")
            ->assertStatus(422)
            ->assertJsonPath('message', self::NOT_FOR_BUSINESS_ADMINS);
        $this->assertSame(1, $admin->tokens()->count());
        $this->as($generalToken)->deleteJson("/api/admin/administrators/{$client->id}/two-factor")->assertNotFound();
        $this->assertTrue($general->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_console_command_removes_it(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $this->makeUser($this->clientRole, 'cliente@example.com');
        $this->panelToken($general, self::PASSWORD);

        $this->artisan('dos-factores:quitar', ['correo' => 'nadie@example.com'])->assertExitCode(1);
        $this->artisan('dos-factores:quitar', ['correo' => 'cliente@example.com'])->assertExitCode(1);
        $this->artisan('dos-factores:quitar', ['correo' => 'negocio@example.com'])
            ->expectsOutput(self::NOT_FOR_BUSINESS_ADMINS)
            ->assertExitCode(1);
        $this->assertTrue($general->fresh()->hasTwoFactorEnabled());

        $this->artisan('dos-factores:quitar', ['correo' => ' General@Example.com '])->assertExitCode(0);
        $this->assertFalse($general->fresh()->hasTwoFactorEnabled());
        $this->assertSame(0, $general->tokens()->count());
    }

    public function test_the_migration_clears_it_from_business_admins_only(): void
    {
        $general = $this->makeUser($this->generalRole, 'general@example.com');
        $admin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $pending = $this->makeUser($this->businessAdminRole, 'pendiente@example.com', $this->business->id);
        $this->panelToken($general, self::PASSWORD);

        // Como estaban cuando era obligatoria para todo el panel: uno la tenia activa con una sesion completa y el otro
        // solo tenia la sesion para configurarla.
        $admin->forceFill(['dos_factores_secreto' => Totp::generateSecret(), 'dos_factores_activado_en' => now(), 'dos_factores_codigos_respaldo' => [Hash::make('AAAABBBB')]])->save();
        $admin->createToken('panel');
        $pending->createToken('panel', [TwoFactorService::SETUP_ABILITY]);

        $migration = require database_path('migrations/2026_12_02_002400_dos_factores_solo_para_el_administrador_general.php');
        $migration->up();

        $admin->refresh();
        $this->assertFalse($admin->hasTwoFactorEnabled());
        $this->assertNull($admin->dos_factores_secreto);
        $this->assertNull($admin->dos_factores_codigos_respaldo);
        $this->assertSame(1, $admin->tokens()->count());
        $this->assertSame(0, $pending->tokens()->count());
        // El administrador general la conserva, con sus sesiones.
        $this->assertTrue($general->fresh()->hasTwoFactorEnabled());
        $this->assertSame(1, $general->tokens()->count());

        // Al deshacerla, las sesiones de los administradores de negocio (abiertas solo con la contraseña) se cierran.
        $migration->down();
        $this->assertSame(0, $admin->tokens()->count());
        $this->assertSame(1, $general->tokens()->count());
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
