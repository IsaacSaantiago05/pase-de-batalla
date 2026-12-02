<?php

namespace Tests\Feature\Auth;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Cada app acepta solo sus cuentas (la del cliente a los clientes y el panel a los administradores),
 * cambiar el correo pide la contrasena actual y cerrar sesion invalida el token en el servidor.
 */
class AppAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123';
    private const INVALID = 'Credenciales inválidas.';
    private const PANEL_ACCOUNT = 'Esta cuenta es del panel de administración. Inicia sesión en el panel.';
    private const CLIENT_ACCOUNT = 'Esta cuenta es de cliente. Inicia sesión en la app de Pase de Batalla.';
    private const SUSPENDED = 'Tu negocio está suspendido. Comunícate con el administrador general.';
    private const EMAIL_LOCKED = 'Tu correo solo lo puede cambiar el administrador general.';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);
        $this->business = Business::query()->create(['nombre' => 'Cafetería', 'estado' => true, 'fecha_registro' => now()]);
    }

    public function test_client_app_accepts_clients_and_rejects_administrators(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $businessAdmin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');

        $this->login('cliente@example.com', 'cliente')
            ->assertOk()
            ->assertJsonPath('data.user.rol', 'CLIENTE')
            ->assertJsonStructure(['data' => ['token']]);
        $this->assertSame(['cliente'], $client->tokens()->pluck('name')->all());

        foreach (['negocio@example.com', 'general@example.com'] as $email) {
            $this->login($email, 'cliente')
                ->assertStatus(422)
                ->assertJsonPath('message', self::PANEL_ACCOUNT)
                ->assertJsonPath('errors.correo.0', self::PANEL_ACCOUNT)
                ->assertJsonMissingPath('data.token');
        }

        // A quien se rechaza no se le crea ninguna sesion.
        $this->assertSame(0, $businessAdmin->tokens()->count());
        $this->assertSame(0, $general->tokens()->count());
    }

    public function test_panel_accepts_administrators_and_rejects_clients(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $businessAdmin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');

        $this->login('negocio@example.com', 'panel')->assertOk()->assertJsonPath('data.user.rol', 'ADMINISTRADOR_NEGOCIO');
        $this->login('general@example.com', 'panel')->assertOk()->assertJsonPath('data.user.rol', 'ADMINISTRADOR_GENERAL');
        $this->assertSame(['panel'], $businessAdmin->tokens()->pluck('name')->all());
        $this->assertSame(['panel'], $general->tokens()->pluck('name')->all());

        $this->login('cliente@example.com', 'panel')
            ->assertStatus(422)
            ->assertJsonPath('message', self::CLIENT_ACCOUNT)
            ->assertJsonPath('errors.correo.0', self::CLIENT_ACCOUNT)
            ->assertJsonMissingPath('data.token');
        $this->assertSame(0, $client->tokens()->count());
    }

    public function test_login_requires_a_known_app(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');

        $this->postJson('/api/auth/login', ['correo' => 'cliente@example.com', 'password' => self::PASSWORD])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['app']);

        foreach (['otra', '', 'CLIENTE', ['cliente']] as $app) {
            $this->postJson('/api/auth/login', ['correo' => 'cliente@example.com', 'password' => self::PASSWORD, 'app' => $app])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['app']);
        }

        $this->assertSame(0, $client->tokens()->count());
    }

    public function test_wrong_password_does_not_reveal_which_app_the_account_belongs_to(): void
    {
        $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->makeUser($this->clienteRole, 'cliente@example.com');

        // Con la contrasena mal, una cuenta de la otra app responde igual que un correo que no existe.
        $this->login('negocio@example.com', 'cliente', 'Incorrecta123')->assertStatus(422)->assertJsonPath('errors.correo.0', self::INVALID);
        $this->login('cliente@example.com', 'panel', 'Incorrecta123')->assertStatus(422)->assertJsonPath('errors.correo.0', self::INVALID);
        $this->login('nadie@example.com', 'cliente', 'Incorrecta123')->assertStatus(422)->assertJsonPath('errors.correo.0', self::INVALID);
    }

    public function test_inactive_account_is_reported_before_the_app_check(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $admin->update(['estado' => false]);

        $this->login('negocio@example.com', 'cliente')->assertStatus(422)->assertJsonPath('errors.correo.0', 'Usuario inactivo.');
    }

    public function test_suspended_business_message_only_shows_in_the_panel(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->business->update(['estado' => false]);

        $this->login('negocio@example.com', 'panel')->assertStatus(422)->assertJsonPath('errors.correo.0', self::SUSPENDED);
        // En la app del cliente no se cuenta nada del negocio: solo que la cuenta no es de esa app.
        $this->login('negocio@example.com', 'cliente')->assertStatus(422)->assertJsonPath('errors.correo.0', self::PANEL_ACCOUNT);
        $this->assertSame(0, $admin->tokens()->count());
    }

    public function test_register_opens_a_client_app_session(): void
    {
        $this->postJson('/api/auth/register', $this->withCaptcha([
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-01',
            'nombre' => 'Ana Cliente',
            'correo' => 'ana@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]))->assertCreated();

        $user = User::query()->where('correo', 'ana@example.com')->firstOrFail();
        $this->assertSame(['cliente'], $user->tokens()->pluck('name')->all());
    }

    public function test_changing_the_email_requires_the_current_password(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $token = $client->createToken('cliente')->plainTextToken;

        $this->withFreshToken($token)->putJson('/api/profile', ['correo' => 'nuevo@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_actual.0', 'Escribe tu contraseña actual para cambiar el correo.');

        $this->withFreshToken($token)->putJson('/api/profile', ['correo' => 'nuevo@example.com', 'password_actual' => 'Incorrecta123'])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_actual.0', 'La contraseña actual no es correcta.');

        $this->assertSame('cliente@example.com', $client->fresh()->correo);

        $this->withFreshToken($token)->putJson('/api/profile', ['correo' => 'nuevo@example.com', 'password_actual' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.correo', 'nuevo@example.com');

        $this->assertSame('nuevo@example.com', $client->fresh()->correo);
    }

    public function test_changing_the_email_closes_the_other_sessions(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $current = $client->createToken('cliente')->plainTextToken;
        $other = $client->createToken('cliente')->plainTextToken;

        $this->withFreshToken($current)->putJson('/api/profile', ['correo' => 'nuevo@example.com', 'password_actual' => self::PASSWORD])->assertOk();

        // Sigue abierta la sesion desde la que se hizo el cambio; la otra ya no sirve.
        $this->assertSame(1, $client->tokens()->count());
        $this->withFreshToken($current)->getJson('/api/auth/me')->assertOk();
        $this->withFreshToken($other)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_changing_only_the_name_does_not_ask_for_the_password(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $current = $client->createToken('cliente')->plainTextToken;
        $client->createToken('cliente');

        $this->withFreshToken($current)->putJson('/api/profile', ['nombre' => 'Nombre Nuevo'])->assertOk()->assertJsonPath('data.nombre', 'Nombre Nuevo');
        // "Editar perfil" reenvia el correo aunque no haya cambiado: tampoco pide la contrasena.
        $this->withFreshToken($current)->putJson('/api/profile', ['nombre' => 'Otro Nombre', 'correo' => 'cliente@example.com'])->assertOk();
        $this->withFreshToken($current)->putJson('/api/profile', ['correo' => 'Cliente@Example.com'])->assertOk();

        // Sin cambio de correo ni de contrasena no se cierra ninguna sesion.
        $this->assertSame(2, $client->tokens()->count());
    }

    public function test_business_administrator_cannot_change_their_own_email(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $token = $admin->createToken('panel')->plainTextToken;

        // Ni con su contrasena: el correo de un administrador de negocio lo cambia el administrador general.
        foreach ([[], ['password_actual' => self::PASSWORD]] as $extra) {
            $this->withFreshToken($token)->putJson('/api/profile', ['correo' => 'otro@example.com', ...$extra])
                ->assertStatus(422)
                ->assertJsonPath('errors.correo.0', self::EMAIL_LOCKED)
                ->assertJsonMissingPath('errors.password_actual');
        }

        $this->assertSame('negocio@example.com', $admin->fresh()->correo);

        // Lo demas de su perfil si lo cambia el, y reenviar su mismo correo no es un cambio.
        $this->withFreshToken($token)->putJson('/api/profile', ['nombre' => 'Nombre Nuevo', 'correo' => 'negocio@example.com'])->assertOk();
        $this->assertSame('Nombre Nuevo', $admin->fresh()->nombre);
        $this->assertSame(1, $admin->tokens()->count());
    }

    public function test_general_administrator_changes_a_business_administrator_email(): void
    {
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
        $admin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->makeUser($this->clienteRole, 'ocupado@example.com');
        $generalToken = $general->createToken('panel')->plainTextToken;
        $adminToken = $admin->createToken('panel')->plainTextToken;

        $this->withFreshToken($generalToken)->putJson('/api/admin/administrators/'.$admin->id, ['correo' => 'ocupado@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('errors.correo.0', 'Ya existe una cuenta con ese correo.');

        // Cambiar otro dato (o reenviar el mismo correo) no cierra las sesiones de esa cuenta.
        $this->withFreshToken($generalToken)->putJson('/api/admin/administrators/'.$admin->id, ['nombre' => 'Otro Nombre', 'correo' => 'negocio@example.com'])->assertOk();
        $this->assertSame(1, $admin->tokens()->count());

        $this->withFreshToken($generalToken)->putJson('/api/admin/administrators/'.$admin->id, ['correo' => 'nuevo@example.com'])
            ->assertOk()
            ->assertJsonPath('data.correo', 'nuevo@example.com');

        // Se cierran las sesiones de esa cuenta y entra con el correo nuevo, ya no con el anterior.
        $this->assertSame(0, $admin->tokens()->count());
        $this->withFreshToken($adminToken)->getJson('/api/auth/me')->assertStatus(401);
        $this->login('negocio@example.com', 'panel')->assertStatus(422)->assertJsonPath('errors.correo.0', self::INVALID);
        $this->login('nuevo@example.com', 'panel')->assertOk();
        // La sesion del administrador general sigue abierta.
        $this->withFreshToken($generalToken)->getJson('/api/auth/me')->assertOk();
    }

    public function test_general_administrator_changes_their_own_email_only_with_the_password(): void
    {
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
        $token = $general->createToken('panel')->plainTextToken;

        // Desde Administradores no: ahi no se pide la contrasena y un token robado bastaria.
        $this->withFreshToken($token)->putJson('/api/admin/administrators/'.$general->id, ['correo' => 'otro@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tu propio correo no se cambia desde aquí: hace falta tu contraseña actual.');

        $this->withFreshToken($token)->putJson('/api/profile', ['correo' => 'otro@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password_actual']);
        $this->assertSame('general@example.com', $general->fresh()->correo);

        $this->withFreshToken($token)->putJson('/api/profile', ['correo' => 'otro@example.com', 'password_actual' => self::PASSWORD])->assertOk();
        $this->assertSame('otro@example.com', $general->fresh()->correo);
    }

    public function test_logout_invalidates_the_session_on_the_server(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $token = $this->login('cliente@example.com', 'cliente')->assertOk()->json('data.token');
        $other = $client->createToken('cliente')->plainTextToken;

        $this->withFreshToken($token)->getJson('/api/auth/me')->assertOk();
        $this->withFreshToken($token)->postJson('/api/auth/logout')->assertOk();

        // El token con el que se cerro sesion ya no sirve; las demas sesiones de la cuenta siguen.
        $this->withFreshToken($token)->getJson('/api/auth/me')->assertStatus(401);
        $this->withFreshToken($other)->getJson('/api/auth/me')->assertOk();
        $this->assertSame(1, $client->tokens()->count());
    }

    private function login(string $email, string $app, string $password = self::PASSWORD): TestResponse
    {
        $this->resetAuth();

        return $this->postJson('/api/auth/login', ['correo' => $email, 'password' => $password, 'app' => $app]);
    }

    private function makeUser(Role $role, string $email, ?int $businessId = null): User
    {
        return User::query()->create([
            'nombre' => 'Usuario '.$email,
            'correo' => $email,
            'password' => self::PASSWORD,
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    // Cada peticion de la prueba empieza sin usuario en memoria, como una peticion real.
    private function resetAuth(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->withoutToken();
    }

    private function withFreshToken(string $token): static
    {
        $this->resetAuth();

        return $this->withToken($token);
    }
}
