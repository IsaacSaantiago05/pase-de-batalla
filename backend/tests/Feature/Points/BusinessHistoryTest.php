<?php

namespace Tests\Feature\Points;

use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Movimientos de puntos que consulta el panel (GET /api/points/business-history): el negocio ve los suyos y el
 * administrador general los de toda la plataforma o los del negocio que elija.
 */
class BusinessHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $businessA;
    private Business $businessB;
    private User $ana;
    private User $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);
        $this->businessA = Business::query()->create(['nombre' => 'Negocio A', 'estado' => true, 'fecha_registro' => now()]);
        $this->businessB = Business::query()->create(['nombre' => 'Negocio B', 'estado' => true, 'fecha_registro' => now()]);
        $this->ana = $this->makeUser($this->clienteRole, 'Ana Cliente', 'ana@example.com');
        $this->luis = $this->makeUser($this->clienteRole, 'Luis Cliente', 'luis@example.com');

        // Del mas antiguo al mas reciente: dos en el negocio A, uno en el B y un bono del pase, que no es de ningun negocio.
        $this->movement($this->ana, $this->businessA, 50, 'GANANCIA');
        $this->movement($this->luis, $this->businessA, -20, 'CANJE');
        $this->movement($this->luis, $this->businessB, 30, 'GANANCIA');
        $this->movement($this->ana, null, 5, 'BONO_NIVEL', 'Nivel 2');
    }

    public function test_business_administrator_sees_only_the_movements_of_their_business(): void
    {
        Sanctum::actingAs($this->makeUser($this->adminNegocioRole, 'Dueño A', 'a@example.com', $this->businessA->id));

        $data = $this->getJson('/api/points/business-history')->assertOk()->json('data');

        $this->assertSame([-20, 50], array_column($data, 'cantidad'));
        $this->assertSame(['Luis Cliente', 'Ana Cliente'], array_column($data, 'usuario_nombre'));
        $this->assertSame(['Negocio A', 'Negocio A'], array_column($data, 'negocio_nombre'));

        // Pedir otro negocio no cambia nada: sigue viendo solo el suyo.
        $other = $this->getJson('/api/points/business-history?negocio_id='.$this->businessB->id)->assertOk()->json('data');
        $this->assertSame([-20, 50], array_column($other, 'cantidad'));
    }

    public function test_general_administrator_sees_the_whole_platform_without_choosing_a_business(): void
    {
        Sanctum::actingAs($this->makeUser($this->adminGeneralRole, 'General', 'general@example.com'));

        $data = $this->getJson('/api/points/business-history')->assertOk()->json('data');

        // Todos los movimientos, tambien el que no es de ningun negocio.
        $this->assertSame([5, 30, -20, 50], array_column($data, 'cantidad'));
        $this->assertSame([null, 'Negocio B', 'Negocio A', 'Negocio A'], array_column($data, 'negocio_nombre'));
        $this->assertSame(['Ana Cliente', 'Luis Cliente', 'Luis Cliente', 'Ana Cliente'], array_column($data, 'usuario_nombre'));
        $this->assertSame('Nivel 2', $data[0]['motivo']);
    }

    public function test_general_administrator_filters_by_business(): void
    {
        Sanctum::actingAs($this->makeUser($this->adminGeneralRole, 'General', 'general@example.com'));

        $data = $this->getJson('/api/points/business-history?negocio_id='.$this->businessB->id)->assertOk()->json('data');
        $this->assertSame([30], array_column($data, 'cantidad'));

        // Un negocio sin movimientos responde una lista vacia, no un error.
        $empty = Business::query()->create(['nombre' => 'Nuevo', 'estado' => true, 'fecha_registro' => now()]);
        $this->assertSame([], $this->getJson('/api/points/business-history?negocio_id='.$empty->id)->assertOk()->json('data'));

        $this->getJson('/api/points/business-history?negocio_id=999999')
            ->assertStatus(422)
            ->assertJsonPath('errors.negocio_id.0', 'El negocio indicado no existe.');
        $this->getJson('/api/points/business-history?negocio_id=abc')
            ->assertStatus(422)
            ->assertJsonPath('errors.negocio_id.0', 'El negocio indicado no es válido.');
    }

    public function test_clients_cannot_see_the_business_history_and_their_own_history_has_no_client_names(): void
    {
        Sanctum::actingAs($this->ana);

        $this->getJson('/api/points/business-history')->assertStatus(403);

        // En su propio historial no viaja el nombre del cliente.
        $own = $this->getJson('/api/points/history')->assertOk()->json('data');
        $this->assertCount(2, $own);
        $this->assertArrayNotHasKey('usuario_nombre', $own[0]);
    }

    public function test_business_administrator_without_a_business_gets_an_error(): void
    {
        Sanctum::actingAs($this->makeUser($this->adminNegocioRole, 'Sin negocio', 'sin@example.com'));

        $this->getJson('/api/points/business-history')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Debes indicar un negocio para consultar historial.');
    }

    private function makeUser(Role $role, string $name, string $email, ?int $businessId = null): User
    {
        return User::query()->create([
            'nombre' => $name,
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    private function movement(User $client, ?Business $business, int $amount, string $type, ?string $reason = null): void
    {
        PointMovement::query()->create([
            'usuario_id' => $client->id,
            'negocio_id' => $business?->id,
            'cantidad' => $amount,
            'tipo' => $type,
            'motivo' => $reason,
            'fecha' => now(),
        ]);
    }
}
