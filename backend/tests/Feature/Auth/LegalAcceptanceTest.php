<?php

namespace Tests\Feature\Auth;

use App\Models\Business;
use App\Models\LegalAcceptance;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Constancia de que cada cuenta acepto los Terminos y Condiciones y el Aviso de Privacidad: que version y cuando.
 * El registro la exige; las cuentas que ya existian y las del panel la dan con POST /api/auth/terms.
 */
class LegalAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private const VERSION = '2026-12-01';
    private const REGISTER_MESSAGE = 'Para crear tu cuenta debes aceptar los Términos y Condiciones y el Aviso de Privacidad.';
    private const ACCEPT_MESSAGE = 'Debes aceptar los Términos y Condiciones y el Aviso de Privacidad.';
    private const VERSION_MESSAGE = 'No se pudo identificar la versión de los términos. Actualiza la app e inténtalo de nuevo.';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);
    }

    public function test_registering_records_the_accepted_version_and_date(): void
    {
        Carbon::setTestNow('2026-12-05 10:30:00');

        $this->postJson('/api/auth/register', $this->registration())
            ->assertCreated()
            ->assertJsonPath('data.user.terminos_aceptados', [self::VERSION]);

        $user = User::query()->where('correo', 'ana@example.com')->firstOrFail();
        $acceptance = LegalAcceptance::query()->where('usuario_id', $user->id)->sole();

        $this->assertSame(self::VERSION, $acceptance->version);
        $this->assertSame('2026-12-05 10:30:00', $acceptance->aceptado_en->format('Y-m-d H:i:s'));
    }

    public function test_an_account_is_not_created_without_accepting(): void
    {
        // El registro admite pocos intentos por minuto; aqui se prueban varios casos seguidos.
        $this->withoutMiddleware(ThrottleRequests::class);

        $cases = [
            [['acepta_terminos' => null], 'acepta_terminos', self::REGISTER_MESSAGE],
            [['acepta_terminos' => false], 'acepta_terminos', self::REGISTER_MESSAGE],
            [['terminos_version' => null], 'terminos_version', self::VERSION_MESSAGE],
            [['terminos_version' => 'la de hoy'], 'terminos_version', self::VERSION_MESSAGE],
            [['terminos_version' => '01/12/2026'], 'terminos_version', self::VERSION_MESSAGE],
        ];

        foreach ($cases as [$changes, $field, $message]) {
            $payload = array_filter([...$this->registration(), ...$changes], fn ($value) => $value !== null);

            $this->postJson('/api/auth/register', $payload)
                ->assertStatus(422)
                ->assertJsonPath('message', $message)
                ->assertJsonPath("errors.$field.0", $message);
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, LegalAcceptance::query()->count());
    }

    public function test_login_and_profile_tell_which_versions_the_account_accepted(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');

        // Cuenta que ya existia antes de pedir la aceptacion: lista vacia.
        $this->postJson('/api/auth/login', ['correo' => 'cliente@example.com', 'password' => 'Password123', 'app' => 'cliente'])
            ->assertOk()
            ->assertJsonPath('data.user.terminos_aceptados', []);

        Sanctum::actingAs($client);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.terminos_aceptados', []);

        $this->postJson('/api/auth/terms', $this->acceptance())
            ->assertOk()
            ->assertJsonPath('message', 'Aceptación guardada correctamente.')
            ->assertJsonPath('data.terminos_aceptados', [self::VERSION]);

        $this->getJson('/api/auth/me')->assertJsonPath('data.terminos_aceptados', [self::VERSION]);
    }

    public function test_panel_accounts_accept_too_and_each_account_keeps_its_own_record(): void
    {
        $business = Business::query()->create(['nombre' => 'Cafetería', 'estado' => true, 'fecha_registro' => now()]);
        $businessAdmin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $business->id);
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');

        foreach ([$businessAdmin, $general] as $admin) {
            Sanctum::actingAs($admin);
            $this->postJson('/api/auth/terms', $this->acceptance())->assertOk();
        }

        $this->assertSame(1, $businessAdmin->legalAcceptances()->count());
        $this->assertSame(1, $general->legalAcceptances()->count());
        $this->assertSame(0, $client->legalAcceptances()->count());

        // La lista de administradores que ve el administrador general no trae las aceptaciones de nadie.
        Sanctum::actingAs($general);
        $list = $this->getJson('/api/admin/administrators')->assertOk();
        $this->assertNotEmpty($list->json('data'));
        $list->assertJsonMissingPath('data.0.terminos_aceptados');
    }

    public function test_accepting_again_keeps_the_first_date_and_a_new_version_adds_a_row(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        Sanctum::actingAs($client);

        Carbon::setTestNow('2026-12-05 10:00:00');
        $this->postJson('/api/auth/terms', $this->acceptance())->assertOk();

        Carbon::setTestNow('2026-12-20 18:00:00');
        $this->postJson('/api/auth/terms', $this->acceptance())->assertOk();

        $first = LegalAcceptance::query()->where('usuario_id', $client->id)->sole();
        $this->assertSame('2026-12-05 10:00:00', $first->aceptado_en->format('Y-m-d H:i:s'));

        // Los documentos cambiaron: la version anterior se conserva y se agrega la nueva.
        $this->postJson('/api/auth/terms', $this->acceptance('2027-03-15'))
            ->assertOk()
            ->assertJsonPath('data.terminos_aceptados', [self::VERSION, '2027-03-15']);

        $this->assertSame(2, LegalAcceptance::query()->where('usuario_id', $client->id)->count());
    }

    public function test_accepting_needs_a_session_the_checkbox_and_a_valid_version(): void
    {
        $this->postJson('/api/auth/terms', $this->acceptance())->assertStatus(401);

        Sanctum::actingAs($this->makeUser($this->clienteRole, 'cliente@example.com'));

        $this->postJson('/api/auth/terms', ['terminos_version' => self::VERSION])
            ->assertStatus(422)
            ->assertJsonPath('message', self::ACCEPT_MESSAGE);
        $this->postJson('/api/auth/terms', ['acepta_terminos' => false, 'terminos_version' => self::VERSION])
            ->assertStatus(422)
            ->assertJsonPath('message', self::ACCEPT_MESSAGE);
        $this->postJson('/api/auth/terms', ['acepta_terminos' => true, 'terminos_version' => 'v2'])
            ->assertStatus(422)
            ->assertJsonPath('message', self::VERSION_MESSAGE);

        $this->assertSame(0, LegalAcceptance::query()->count());
    }

    public function test_deleting_an_account_deletes_its_acceptances(): void
    {
        // Dar de baja un negocio borra a sus administradores: sus aceptaciones no deben impedirlo.
        $business = Business::query()->create(['nombre' => 'Cafetería', 'estado' => true, 'fecha_registro' => now()]);
        $businessAdmin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $business->id);
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');

        Sanctum::actingAs($businessAdmin);
        $this->postJson('/api/auth/terms', $this->acceptance())->assertOk();
        Sanctum::actingAs($general);
        $this->postJson('/api/auth/terms', $this->acceptance())->assertOk();

        $this->postJson("/api/businesses/{$business->id}/baja", ['confirmacion' => 'Cafetería'])->assertOk();

        $this->assertDatabaseMissing('usuarios', ['id' => $businessAdmin->id]);
        $this->assertDatabaseMissing('aceptaciones_legales', ['usuario_id' => $businessAdmin->id]);
        $this->assertDatabaseHas('aceptaciones_legales', ['usuario_id' => $general->id, 'version' => self::VERSION]);
    }

    private function registration(): array
    {
        return $this->withCaptcha([
            'nombre' => 'Ana Cliente',
            'correo' => 'ana@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            ...$this->acceptance(),
        ]);
    }

    private function acceptance(string $version = self::VERSION): array
    {
        return ['acepta_terminos' => true, 'terminos_version' => $version];
    }

    private function makeUser(Role $role, string $email, ?int $businessId = null): User
    {
        return User::query()->create([
            'nombre' => 'Usuario '.$email,
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }
}
