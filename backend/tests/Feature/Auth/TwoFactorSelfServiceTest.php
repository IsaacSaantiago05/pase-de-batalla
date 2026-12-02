<?php

namespace Tests\Feature\Auth;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Desde "Mi cuenta" del panel, el administrador general consulta su verificacion en dos pasos, pide codigos de
 * respaldo nuevos y la cambia a otro telefono. Las dos acciones piden la contraseña actual y un codigo (de la app o de
 * respaldo). Los administradores de negocio no la usan.
 */
class TwoFactorSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123';

    private Role $clientRole;
    private Role $businessAdminRole;
    private Role $generalRole;
    private Business $business;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clientRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->businessAdminRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->generalRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);
        $this->business = Business::query()->create(['nombre' => 'Cafetería', 'estado' => true, 'fecha_registro' => now()]);
        $this->admin = $this->makeUser($this->generalRole, 'general@example.com');
    }

    public function test_the_account_sees_its_status_and_remaining_recovery_codes(): void
    {
        [$token, $codes] = $this->activate($this->admin);

        $this->as($token)->getJson('/api/auth/two-factor')
            ->assertOk()
            ->assertJsonPath('data.activa', true)
            ->assertJsonPath('data.codigos_respaldo_restantes', TwoFactorService::RECOVERY_CODES)
            ->assertJsonPath('data.activada_en', $this->admin->fresh()->dos_factores_activado_en->toIso8601String());

        // Entrar con un codigo de respaldo lo gasta.
        $this->loginWith('general@example.com', ['codigo_respaldo' => $codes[0]])->assertOk();
        $this->as($token)->getJson('/api/auth/two-factor')->assertJsonPath('data.codigos_respaldo_restantes', TwoFactorService::RECOVERY_CODES - 1);
    }

    public function test_only_full_panel_sessions_reach_these_routes(): void
    {
        // La sesion de una cuenta que aun no la configura solo sirve para configurarla.
        $setupToken = $this->login('general@example.com')->json('data.token');
        foreach (['/api/auth/two-factor/recovery-codes', '/api/auth/two-factor/change', '/api/auth/two-factor/change/confirm'] as $path) {
            $this->as($setupToken)->postJson($path, ['password_actual' => self::PASSWORD, 'codigo' => '123456'])
                ->assertForbidden()
                ->assertJsonPath('message', TwoFactorService::SETUP_REQUIRED);
        }
        $this->as($setupToken)->getJson('/api/auth/two-factor')->assertForbidden();

        // Un administrador de negocio entra solo con la contraseña y no tiene nada que cambiar aqui.
        $businessAdmin = $this->makeUser($this->businessAdminRole, 'negocio@example.com', $this->business->id);
        $businessToken = $this->panelToken($businessAdmin, self::PASSWORD);
        $this->as($businessToken)->getJson('/api/auth/two-factor')->assertForbidden();
        foreach (['/api/auth/two-factor/recovery-codes', '/api/auth/two-factor/change', '/api/auth/two-factor/change/confirm'] as $path) {
            $this->as($businessToken)->postJson($path, ['password_actual' => self::PASSWORD, 'codigo' => '123456'])
                ->assertForbidden()
                ->assertJsonPath('message', 'No tienes permisos para realizar esta acción.');
        }

        // Una cuenta de cliente no tiene verificacion en dos pasos.
        $this->makeUser($this->clientRole, 'cliente@example.com');
        $this->forgetAuthentication();
        $clientToken = $this->postJson('/api/auth/login', ['correo' => 'cliente@example.com', 'password' => self::PASSWORD, 'app' => 'cliente'])->json('data.token');
        $this->as($clientToken)->getJson('/api/auth/two-factor')->assertForbidden();
        $this->as($clientToken)->postJson('/api/auth/two-factor/recovery-codes', ['password_actual' => self::PASSWORD, 'codigo' => '123456'])->assertForbidden();
    }

    public function test_new_recovery_codes_need_the_password_and_a_code(): void
    {
        [$token, $oldCodes] = $this->activate($this->admin);
        $secret = $this->admin->fresh()->dos_factores_secreto;

        $this->as($token)->postJson('/api/auth/two-factor/recovery-codes', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_actual.0', 'Escribe tu contraseña actual.')
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CODE_REQUIRED);

        // Con la contraseña equivocada no se revisa el codigo: el de respaldo no se gasta.
        $this->as($token)->postJson('/api/auth/two-factor/recovery-codes', ['password_actual' => 'Otra123!', 'codigo_respaldo' => $oldCodes[0]])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_actual.0', TwoFactorService::WRONG_PASSWORD);
        $this->assertCount(TwoFactorService::RECOVERY_CODES, $this->admin->fresh()->dos_factores_codigos_respaldo);

        $this->as($token)->postJson('/api/auth/two-factor/recovery-codes', ['password_actual' => self::PASSWORD, 'codigo' => $this->wrongCode($secret)])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::WRONG_CODE);

        $sessions = $this->admin->tokens()->count();
        $newCodes = $this->as($token)->postJson('/api/auth/two-factor/recovery-codes', ['password_actual' => self::PASSWORD, 'codigo' => $this->currentTotpCode($this->admin)])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('data.codigos_respaldo');

        $this->assertCount(TwoFactorService::RECOVERY_CODES, $newCodes);
        $this->assertEmpty(array_intersect($oldCodes, $newCodes));
        // No cierra sesiones.
        $this->assertSame($sessions, $this->admin->tokens()->count());

        // Los anteriores ya no sirven; los nuevos si.
        $this->loginWith('general@example.com', ['codigo_respaldo' => $oldCodes[1]])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo_respaldo.0', TwoFactorService::WRONG_RECOVERY_CODE);
        $this->loginWith('general@example.com', ['codigo_respaldo' => $newCodes[0]])->assertOk();
    }

    public function test_a_recovery_code_also_proves_who_it_is_and_gets_used(): void
    {
        [$token, $codes] = $this->activate($this->admin);

        $this->as($token)->postJson('/api/auth/two-factor/recovery-codes', ['password_actual' => self::PASSWORD, 'codigo_respaldo' => $codes[3]])->assertOk();

        // Ese codigo ya se uso (y de todos modos los anteriores se reemplazaron).
        $this->as($token)->postJson('/api/auth/two-factor/recovery-codes', ['password_actual' => self::PASSWORD, 'codigo_respaldo' => $codes[3]])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo_respaldo.0', TwoFactorService::WRONG_RECOVERY_CODE);
    }

    public function test_changing_phone_keeps_the_old_one_until_the_new_one_is_confirmed(): void
    {
        [$token, $oldCodes] = $this->activate($this->admin);
        $otherSession = $this->panelToken($this->admin, self::PASSWORD);
        $oldSecret = $this->admin->fresh()->dos_factores_secreto;

        // Sin la contraseña correcta no hay clave nueva.
        $this->as($token)->postJson('/api/auth/two-factor/change', ['password_actual' => 'Otra123!', 'codigo' => $this->currentTotpCode($this->admin)])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_actual.0', TwoFactorService::WRONG_PASSWORD);
        $this->as($token)->postJson('/api/auth/two-factor/change/confirm', ['codigo' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CHANGE_EXPIRED);

        $change = $this->as($token)->postJson('/api/auth/two-factor/change', ['password_actual' => self::PASSWORD, 'codigo' => $this->currentTotpCode($this->admin)])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.vence_en', TwoFactorService::CHANGE_MINUTES * 60);
        $newSecret = $change->json('data.secreto');
        $this->assertNotSame($oldSecret, $newSecret);
        $this->assertSame(Totp::uri($newSecret, 'general@example.com', 'Pase de Batalla'), $change->json('data.uri'));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $change->json('data.qr'));

        // Mientras no se confirma, el telefono de siempre sigue sirviendo.
        $this->assertSame($oldSecret, $this->admin->fresh()->dos_factores_secreto);
        $this->loginWith('general@example.com', ['codigo' => $this->currentTotpCode($this->admin)])->assertOk();

        // Un codigo del telefono viejo no confirma el nuevo.
        $this->as($token)->postJson('/api/auth/two-factor/change/confirm', ['codigo' => $this->currentTotpCode($this->admin)])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::WRONG_CODE);

        $newCodes = $this->as($token)->postJson('/api/auth/two-factor/change/confirm', ['codigo' => Totp::codeAt($newSecret, Totp::step(now()->getTimestamp()))])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('data.codigos_respaldo');
        $this->assertCount(TwoFactorService::RECOVERY_CODES, $newCodes);
        $this->assertSame($newSecret, $this->admin->fresh()->dos_factores_secreto);

        // Esta sesion sigue; las demas se cerraron.
        $this->as($token)->getJson('/api/auth/two-factor')->assertOk();
        $this->as($otherSession)->getJson('/api/auth/two-factor')->assertUnauthorized();

        // El telefono viejo y los codigos de respaldo anteriores ya no sirven; el nuevo si.
        $this->travel(Totp::PERIOD)->seconds();
        $this->loginWith('general@example.com', ['codigo' => Totp::codeAt($oldSecret, Totp::step(now()->getTimestamp()))])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::WRONG_CODE);
        $this->loginWith('general@example.com', ['codigo_respaldo' => $oldCodes[0]])->assertStatus(422);
        $this->loginWith('general@example.com', ['codigo' => Totp::codeAt($newSecret, Totp::step(now()->getTimestamp()))])->assertOk();

        // La clave nueva se usa una sola vez para confirmar.
        $this->as($token)->postJson('/api/auth/two-factor/change/confirm', ['codigo' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CHANGE_EXPIRED);
    }

    public function test_someone_who_lost_the_phone_changes_it_with_a_recovery_code(): void
    {
        [, $codes] = $this->activate($this->admin);

        // Entra con un codigo de respaldo y cambia de telefono con otro.
        $token = $this->loginWith('general@example.com', ['codigo_respaldo' => $codes[0]])->assertOk()->json('data.token');
        $newSecret = $this->as($token)->postJson('/api/auth/two-factor/change', ['password_actual' => self::PASSWORD, 'codigo_respaldo' => $codes[1]])
            ->assertOk()
            ->json('data.secreto');
        $this->as($token)->postJson('/api/auth/two-factor/change/confirm', ['codigo' => Totp::codeAt($newSecret, Totp::step(now()->getTimestamp()))])->assertOk();

        $this->assertSame($newSecret, $this->admin->fresh()->dos_factores_secreto);
    }

    public function test_the_new_key_expires_if_it_is_not_confirmed_in_time(): void
    {
        [$token] = $this->activate($this->admin);
        $newSecret = $this->as($token)->postJson('/api/auth/two-factor/change', ['password_actual' => self::PASSWORD, 'codigo' => $this->currentTotpCode($this->admin)])
            ->json('data.secreto');

        $this->travel(TwoFactorService::CHANGE_MINUTES + 1)->minutes();

        $this->as($token)->postJson('/api/auth/two-factor/change/confirm', ['codigo' => Totp::codeAt($newSecret, Totp::step(now()->getTimestamp()))])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CHANGE_EXPIRED);
        $this->assertNotSame($newSecret, $this->admin->fresh()->dos_factores_secreto);
    }

    public function test_wrong_passwords_and_codes_count_toward_the_same_lock_as_the_login(): void
    {
        [$token] = $this->activate($this->admin);

        // Desde IP distintas, para que el limite no sea el de cada IP sino el de la cuenta.
        for ($i = 1; $i <= TwoFactorService::MAX_FAILURES_PER_HOUR; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.1.$i"]);
            $this->as($token)->postJson('/api/auth/two-factor/change', ['password_actual' => 'Otra123!', 'codigo' => '123456'])->assertStatus(422);
        }

        // Ni con los datos correctos, ni al iniciar sesion.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.1']);
        $this->as($token)->postJson('/api/auth/two-factor/recovery-codes', ['password_actual' => self::PASSWORD, 'codigo' => $this->currentTotpCode($this->admin)])
            ->assertStatus(429);
        $this->loginWith('general@example.com', ['codigo' => $this->currentTotpCode($this->admin)])->assertStatus(429);
    }

    public function test_removing_it_discards_a_pending_change(): void
    {
        [$token] = $this->activate($this->admin);
        $this->as($token)->postJson('/api/auth/two-factor/change', ['password_actual' => self::PASSWORD, 'codigo' => $this->currentTotpCode($this->admin)])->assertOk();

        $this->artisan('dos-factores:quitar', ['correo' => 'general@example.com'])->assertExitCode(0);

        // La configura de nuevo desde cero; la clave pendiente del cambio ya no existe.
        $newToken = $this->panelToken($this->admin, self::PASSWORD);
        $this->as($newToken)->postJson('/api/auth/two-factor/change/confirm', ['codigo' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', TwoFactorService::CHANGE_EXPIRED);
    }

    /**
     * Activa la verificacion en dos pasos como la primera vez que se entra al panel.
     *
     * @return array{0: string, 1: list<string>}  La sesion completa y los codigos de respaldo.
     */
    private function activate(User $user): array
    {
        $setupToken = $this->login($user->correo)->json('data.token');
        $this->as($setupToken)->postJson('/api/auth/two-factor/setup')->assertOk();
        $confirm = $this->as($setupToken)->postJson('/api/auth/two-factor/confirm', ['codigo' => $this->currentTotpCode($user)])->assertOk();

        return [$confirm->json('data.token'), $confirm->json('data.codigos_respaldo')];
    }

    /**
     * Inicia sesion en el panel con la contraseña y el factor dado (`codigo` o `codigo_respaldo`).
     *
     * @param  array<string, string>  $factor
     */
    private function loginWith(string $email, array $factor): TestResponse
    {
        $challenge = $this->login($email)->assertOk()->json('data.dos_factores.desafio');
        $this->forgetAuthentication();

        return $this->postJson('/api/auth/two-factor/login', ['desafio' => $challenge, ...$factor]);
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
