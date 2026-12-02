<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\UserController;
use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET /api/users con sus filtros (lo usa la pantalla "Usuarios" del panel) y el limite de no desactivar la cuenta
 * propia por PATCH /api/users/{user}/status ni por PUT /api/users/{user}.
 */
class UserListTest extends TestCase
{
    use RefreshDatabase;

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;
    private Business $otherBusiness;
    private User $general;
    private User $businessAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->business = Business::query()->create(['nombre' => 'Cafe Central', 'estado' => true, 'fecha_registro' => now()]);
        $this->otherBusiness = Business::query()->create(['nombre' => 'Otro Negocio', 'estado' => true, 'fecha_registro' => now()]);

        $this->general = $this->makeUser($this->adminGeneralRole, 'Zoe General', 'general@example.com');
        $this->businessAdmin = $this->makeUser($this->adminNegocioRole, 'Marta Negocio', 'marta@example.com', $this->business->id);
    }

    public function test_general_admin_lists_every_account_in_alphabetical_order_with_the_business_name(): void
    {
        $this->makeClientOf($this->business, 'beto Cliente', 'beto@example.com');
        $this->makeClientOf($this->otherBusiness, 'Ana Cliente', 'ana@example.com');
        $deleted = $this->makeUser($this->clienteRole, 'Aaron Eliminado', 'eliminado@example.com');
        $deleted->forceFill(['eliminada_en' => now()])->save();

        Sanctum::actingAs($this->general);

        $response = $this->getJson('/api/users')->assertOk();

        // Sin distinguir mayusculas, y sin las cuentas que su dueño elimino.
        $this->assertSame(['Ana Cliente', 'beto Cliente', 'Marta Negocio', 'Zoe General'], collect($response->json('data'))->pluck('nombre')->all());

        $marta = collect($response->json('data'))->firstWhere('correo', 'marta@example.com');
        $this->assertSame('ADMINISTRADOR_NEGOCIO', $marta['rol']);
        $this->assertSame('Cafe Central', $marta['negocio']);
        $this->assertNull(collect($response->json('data'))->firstWhere('correo', 'ana@example.com')['negocio']);
    }

    public function test_search_matches_part_of_the_name_or_the_email_ignoring_case(): void
    {
        $this->makeClientOf($this->business, 'Ana Lopez', 'ana@example.com');
        $this->makeClientOf($this->business, 'Beto Ruiz', 'beto.lopez@correo.mx');
        $this->makeClientOf($this->business, 'Carla Diaz', 'carla@example.com');

        Sanctum::actingAs($this->general);

        $this->assertSame(['Ana Lopez', 'Beto Ruiz'], $this->names('/api/users?buscar=LOPEZ'));
        $this->assertSame(['Beto Ruiz'], $this->names('/api/users?buscar='.urlencode(' correo.MX ')));
        $this->assertSame([], $this->names('/api/users?buscar=nadie'));

        // Vacio no filtra.
        $this->assertCount(5, $this->names('/api/users?buscar='));
    }

    public function test_search_treats_like_wildcards_as_plain_text(): void
    {
        $this->makeClientOf($this->business, 'Ana', 'ana_lopez@example.com');
        $this->makeClientOf($this->business, 'Beto', 'betoxlopez@example.com');
        $this->makeClientOf($this->business, 'Cien 100%', 'cien@example.com');

        Sanctum::actingAs($this->general);

        // `_` y `%` no son comodines: solo encuentran a quien los tiene escritos.
        $this->assertSame(['Ana'], $this->names('/api/users?buscar=a_l'));
        $this->assertSame(['Cien 100%'], $this->names('/api/users?buscar='.urlencode('100%')));
        $this->assertSame(['Cien 100%'], $this->names('/api/users?buscar='.urlencode('%')));
        $this->assertSame([], $this->names('/api/users?buscar='.urlencode('!')));
    }

    public function test_filters_by_role_and_by_status(): void
    {
        $this->makeClientOf($this->business, 'Ana Activa', 'ana@example.com');
        $inactive = $this->makeClientOf($this->business, 'Beto Inactivo', 'beto@example.com');
        $inactive->update(['estado' => false]);
        $this->businessAdmin->update(['estado' => false]);

        Sanctum::actingAs($this->general);

        $this->assertSame(['Ana Activa', 'Beto Inactivo'], $this->names('/api/users?rol=CLIENTE'));
        $this->assertSame(['Marta Negocio'], $this->names('/api/users?rol=ADMINISTRADOR_NEGOCIO'));
        $this->assertSame(['Zoe General'], $this->names('/api/users?rol=ADMINISTRADOR_GENERAL'));

        $this->assertSame(['Ana Activa', 'Zoe General'], $this->names('/api/users?estado=1'));
        $this->assertSame(['Beto Inactivo', 'Marta Negocio'], $this->names('/api/users?estado=0'));
        $this->assertSame(['Beto Inactivo'], $this->names('/api/users?estado=0&rol=CLIENTE'));
        $this->assertSame(['Ana Activa'], $this->names('/api/users?estado=true&rol=CLIENTE&buscar=ana'));

        // Un valor que no se reconoce se ignora, como en los demas listados.
        $this->assertCount(4, $this->names('/api/users?rol=OTRO&estado=quizas'));
        $this->assertCount(4, $this->names('/api/users?rol[]=CLIENTE&buscar[]=ana&estado[]=1'));
    }

    public function test_paginates_with_per_page(): void
    {
        foreach (['Ana', 'Beto', 'Carla', 'Dario', 'Elena'] as $name) {
            $this->makeClientOf($this->business, $name, mb_strtolower($name).'@example.com');
        }

        Sanctum::actingAs($this->general);

        $this->assertSame(['Ana', 'Beto'], $this->names('/api/users?rol=CLIENTE&per_page=2'));
        $this->assertSame(['Carla', 'Dario'], $this->names('/api/users?rol=CLIENTE&per_page=2&page=2'));
        $this->assertSame(['Elena'], $this->names('/api/users?rol=CLIENTE&per_page=2&page=3'));
        $this->assertSame([], $this->names('/api/users?rol=CLIENTE&per_page=2&page=4'));

        // Hasta 100 por pagina.
        $this->assertCount(7, $this->names('/api/users?per_page=500'));
    }

    public function test_business_admin_filters_only_among_their_own_clients(): void
    {
        $this->makeClientOf($this->business, 'Ana Propia', 'ana@example.com');
        $this->makeClientOf($this->otherBusiness, 'Ana Ajena', 'ana.ajena@example.com');

        Sanctum::actingAs($this->businessAdmin);

        $this->assertSame(['Ana Propia'], $this->names('/api/users?buscar=ana'));
        $this->assertSame([], $this->names('/api/users?rol=ADMINISTRADOR_GENERAL'));
        $this->assertSame([], $this->names('/api/users?buscar=zoe'));
    }

    public function test_general_admin_cannot_deactivate_their_own_account(): void
    {
        Sanctum::actingAs($this->general);

        $this->patchJson("/api/users/{$this->general->id}/status", ['estado' => false])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', UserController::OWN_STATUS_MESSAGE);

        $this->putJson("/api/users/{$this->general->id}", ['estado' => false])
            ->assertStatus(422)
            ->assertJsonPath('message', UserController::OWN_STATUS_MESSAGE);

        $this->assertTrue($this->general->fresh()->isActive());

        // Dejarla activa no cambia nada y se permite.
        $this->patchJson("/api/users/{$this->general->id}/status", ['estado' => true])->assertOk();
        $this->putJson("/api/users/{$this->general->id}", ['nombre' => 'Zoe', 'estado' => true])->assertOk()->assertJsonPath('data.nombre', 'Zoe');

        // A otro administrador general si lo puede desactivar.
        $other = $this->makeUser($this->adminGeneralRole, 'Otro General', 'otro.general@example.com');
        $this->patchJson("/api/users/{$other->id}/status", ['estado' => false])->assertOk()->assertJsonPath('data.estado', false);
        $this->assertFalse($other->fresh()->isActive());
    }

    /**
     * @return list<string>
     */
    private function names(string $url): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('nombre')->all();
    }

    private function makeUser(Role $role, string $name, string $email, ?int $businessId = null): User
    {
        return User::query()->create([
            'nombre' => $name,
            'correo' => $email,
            'password' => 'Password123!',
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    // Cliente de un negocio: no le pertenece, pero tiene movimientos de puntos en el.
    private function makeClientOf(Business $business, string $name, string $email): User
    {
        $client = $this->makeUser($this->clienteRole, $name, $email);

        PointMovement::query()->create([
            'usuario_id' => $client->id,
            'negocio_id' => $business->id,
            'qr_id' => null,
            'cantidad' => 10,
            'tipo' => 'GANANCIA',
            'fecha' => now(),
        ]);

        return $client;
    }
}
