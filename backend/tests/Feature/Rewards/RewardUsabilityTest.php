<?php

namespace Tests\Feature\Rewards;

use App\Models\Business;
use App\Models\QrCode;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Editar una recompensa ya creada, contador de canjes por atender y nombre de quien canjeo cada QR del listado.
 */
class RewardUsabilityTest extends TestCase
{
    use RefreshDatabase;

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $businessA;
    private Business $businessB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->businessA = Business::query()->create(['nombre' => 'Negocio A', 'estado' => true, 'fecha_registro' => now()]);
        $this->businessB = Business::query()->create(['nombre' => 'Negocio B', 'estado' => true, 'fecha_registro' => now()]);
    }

    public function test_business_admin_edits_name_description_and_points_of_own_reward(): void
    {
        $reward = $this->createReward($this->businessA->id);
        Sanctum::actingAs($this->createUser('admin.editar@example.test', $this->adminNegocioRole, $this->businessA->id));

        $this->putJson('/api/rewards/'.$reward->id, ['nombre' => 'Café grande', 'descripcion' => null, 'puntos_requeridos' => 45])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Café grande')
            ->assertJsonPath('data.descripcion', null)
            ->assertJsonPath('data.puntos_requeridos', 45)
            ->assertJsonPath('data.cantidad_disponible', 5);

        $this->putJson('/api/rewards/'.$reward->id, ['nombre' => '', 'puntos_requeridos' => 0])
            ->assertStatus(422)
            ->assertJsonPath('errors.nombre.0', 'Escribe el nombre de la recompensa.')
            ->assertJsonPath('errors.puntos_requeridos.0', 'Los puntos requeridos deben ser al menos 1.');

        $this->assertSame('Café grande', $reward->fresh()->nombre);
    }

    public function test_business_admin_cannot_edit_rewards_of_another_business(): void
    {
        $reward = $this->createReward($this->businessB->id);
        Sanctum::actingAs($this->createUser('admin.ajeno@example.test', $this->adminNegocioRole, $this->businessA->id));

        $this->putJson('/api/rewards/'.$reward->id, ['nombre' => 'Otro nombre'])->assertForbidden();
        $this->assertSame('Recompensa', $reward->fresh()->nombre);
    }

    public function test_summary_counts_undelivered_redemptions_of_each_business(): void
    {
        $client = $this->createUser('cliente.resumen@example.test', $this->clienteRole);
        $rewardA = $this->createReward($this->businessA->id);
        $rewardB = $this->createReward($this->businessB->id);
        foreach (['PENDIENTE', 'CONFIRMADO', 'COMPLETADO', 'CANCELADO'] as $status) {
            $this->createRedemption($client, $rewardA, $status);
        }
        $this->createRedemption($client, $rewardB, 'PENDIENTE');

        Sanctum::actingAs($this->createUser('admin.resumen@example.test', $this->adminNegocioRole, $this->businessA->id));
        $this->getJson('/api/redemptions/business/summary')->assertOk()->assertJsonPath('data.por_atender', 2);

        Sanctum::actingAs($this->createUser('general.resumen@example.test', $this->adminGeneralRole));
        $this->getJson('/api/redemptions/business/summary')->assertOk()->assertJsonPath('data.por_atender', 3);

        Sanctum::actingAs($client);
        $this->getJson('/api/redemptions/business/summary')->assertForbidden();
    }

    public function test_panel_reward_list_is_paged_and_summary_counts_everything(): void
    {
        for ($i = 0; $i < 23; $i++) {
            $this->createReward($this->businessA->id);
        }
        Reward::query()->create([
            'negocio_id' => $this->businessA->id, 'nombre' => 'Agotada', 'puntos_requeridos' => 10, 'cantidad_disponible' => 0, 'estado' => true,
        ]);
        Reward::query()->create([
            'negocio_id' => $this->businessA->id, 'nombre' => 'Inactiva sin existencias', 'puntos_requeridos' => 10, 'cantidad_disponible' => 0, 'estado' => false,
        ]);
        $this->createReward($this->businessB->id);

        Sanctum::actingAs($this->createUser('admin.paginas@example.test', $this->adminNegocioRole, $this->businessA->id));
        $first = $this->getJson('/api/rewards?per_page=20&page=1')->assertOk()->json('data');
        $second = $this->getJson('/api/rewards?per_page=20&page=2')->assertOk()->json('data');
        $this->assertCount(20, $first);
        $this->assertCount(5, $second);
        $this->assertSame([], array_intersect(array_column($first, 'id'), array_column($second, 'id')));
        $this->getJson('/api/rewards/summary')->assertOk()->assertJsonPath('data.total', 25)->assertJsonPath('data.agotadas', 1);

        Sanctum::actingAs($this->createUser('general.paginas@example.test', $this->adminGeneralRole));
        $this->getJson('/api/rewards/summary')->assertOk()->assertJsonPath('data.total', 26);
        $this->getJson('/api/rewards/summary?negocio_id='.$this->businessB->id)->assertOk()->assertJsonPath('data.total', 1);

        Sanctum::actingAs($this->createUser('cliente.paginas@example.test', $this->clienteRole));
        $this->getJson('/api/rewards/summary')->assertForbidden();
    }

    public function test_qr_list_shows_who_redeemed_each_code(): void
    {
        $client = $this->createUser('cliente.listaqr@example.test', $this->clienteRole);
        $used = QrCode::query()->create([
            'negocio_id' => $this->businessA->id, 'token' => 'TOKEN-LISTA-USADO', 'puntos' => 10, 'estado' => 'UTILIZADO',
            'fecha_creacion' => now(), 'fecha_uso' => now(), 'usuario_id' => $client->id,
        ]);
        $active = QrCode::query()->create([
            'negocio_id' => $this->businessA->id, 'token' => 'TOKEN-LISTA-ACTIVO', 'puntos' => 10, 'estado' => 'ACTIVO',
            'fecha_creacion' => now(), 'fecha_expiracion' => now()->addSeconds(30),
        ]);

        Sanctum::actingAs($this->createUser('admin.listaqr@example.test', $this->adminNegocioRole, $this->businessA->id));
        $rows = collect($this->getJson('/api/qr')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame($client->nombre, $rows[$used->id]['usuario_nombre']);
        $this->assertNull($rows[$active->id]['usuario_nombre']);
    }

    private function createUser(string $correo, Role $role, ?int $businessId = null): User
    {
        return $this->verified(User::query()->create([
            'nombre' => 'Cuenta '.strtok($correo, '@'),
            'correo' => $correo,
            'password' => 'Password123',
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]));
    }

    private function createReward(int $businessId): Reward
    {
        return Reward::query()->create([
            'negocio_id' => $businessId,
            'nombre' => 'Recompensa',
            'descripcion' => 'Descripción',
            'puntos_requeridos' => 10,
            'cantidad_disponible' => 5,
            'estado' => true,
        ]);
    }

    private function createRedemption(User $client, Reward $reward, string $status): Redemption
    {
        return Redemption::query()->create([
            'usuario_id' => $client->id,
            'recompensa_id' => $reward->id,
            'puntos_utilizados' => 10,
            'estado' => $status,
            'fecha' => now(),
        ]);
    }
}
