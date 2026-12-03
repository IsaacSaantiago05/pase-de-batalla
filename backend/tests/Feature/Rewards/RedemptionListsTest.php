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
 * Listas largas de canjes y recompensas (pestañas y "Ver mas"), recompensa por id y estado del QR para el cajero.
 */
class RedemptionListsTest extends TestCase
{
    use RefreshDatabase;

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Business $businessA;
    private Business $businessB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);

        $this->businessA = Business::query()->create(['nombre' => 'Negocio A', 'estado' => true, 'fecha_registro' => now()]);
        $this->businessB = Business::query()->create(['nombre' => 'Negocio B', 'estado' => true, 'fecha_registro' => now()]);
    }

    public function test_pending_redemptions_stay_reachable_after_many_newer_ones(): void
    {
        $client = $this->createClient('cliente.listas@example.test');
        $reward = $this->createReward($this->businessA->id);

        // El pendiente mas viejo queda detras de 25 canjes ya entregados.
        $oldest = $this->createRedemption($client, $reward, 'PENDIENTE');
        $confirmed = $this->createRedemption($client, $reward, 'CONFIRMADO');
        for ($i = 0; $i < 25; $i++) {
            $this->createRedemption($client, $reward, 'COMPLETADO');
        }
        $cancelled = $this->createRedemption($client, $reward, 'CANCELADO');

        Sanctum::actingAs($this->createBusinessAdmin('admin.listas@example.test', $this->businessA->id));

        $pending = $this->getJson('/api/redemptions/business?vista=por_atender')->assertOk()->json('data');
        $this->assertSame([$oldest->id, $confirmed->id], array_column($pending, 'id'));

        $history = $this->getJson('/api/redemptions/business?vista=historial')->assertOk()->json('data');
        $this->assertCount(20, $history);
        $this->assertSame($cancelled->id, $history[0]['id']);
        $this->assertNotContains($oldest->id, array_column($history, 'id'));

        // "Ver mas" pide lo que sigue al ultimo que ya se tiene.
        $next = $this->getJson('/api/redemptions/business?vista=historial&antes_de='.end($history)['id'])->assertOk()->json('data');
        $this->assertCount(6, $next);
        $this->assertSame([], array_intersect(array_column($history, 'id'), array_column($next, 'id')));

        $afterOldest = $this->getJson('/api/redemptions/business?vista=por_atender&despues_de='.$oldest->id)->assertOk()->json('data');
        $this->assertSame([$confirmed->id], array_column($afterOldest, 'id'));

        $this->getJson('/api/redemptions/business?vista=otra')->assertStatus(422);
    }

    public function test_business_admin_only_sees_own_redemptions_in_each_view(): void
    {
        $client = $this->createClient('cliente.aislado@example.test');
        $this->createRedemption($client, $this->createReward($this->businessB->id), 'PENDIENTE');
        $own = $this->createRedemption($client, $this->createReward($this->businessA->id), 'PENDIENTE');

        Sanctum::actingAs($this->createBusinessAdmin('admin.aislado@example.test', $this->businessA->id));

        $pending = $this->getJson('/api/redemptions/business?vista=por_atender&negocio_id='.$this->businessB->id)->assertOk()->json('data');
        $this->assertSame([$own->id], array_column($pending, 'id'));
    }

    public function test_client_history_and_rewards_can_be_paged(): void
    {
        $client = $this->createClient('cliente.paginas@example.test');
        $reward = $this->createReward($this->businessA->id);
        for ($i = 0; $i < 23; $i++) {
            $this->createRedemption($client, $reward, 'PENDIENTE');
        }
        for ($i = 0; $i < 22; $i++) {
            $this->createReward($i % 2 === 0 ? $this->businessA->id : $this->businessB->id);
        }

        Sanctum::actingAs($client);

        $this->assertCount(20, $this->getJson('/api/redemptions/my')->assertOk()->json('data'));
        $this->assertCount(3, $this->getJson('/api/redemptions/my?page=2')->assertOk()->json('data'));

        $this->assertCount(20, $this->getJson('/api/rewards')->assertOk()->json('data'));
        $this->assertCount(3, $this->getJson('/api/rewards?page=2')->assertOk()->json('data'));

        // Filtro por negocio: 1 + 11 recompensas del negocio A.
        $fromA = $this->getJson('/api/rewards?negocio_id='.$this->businessA->id.'&per_page=100')->assertOk()->json('data');
        $this->assertCount(12, $fromA);
        $this->assertSame([$this->businessA->id], array_values(array_unique(array_column($fromA, 'negocio_id'))));
    }

    public function test_reward_can_be_opened_by_id_only_when_the_client_can_redeem_it(): void
    {
        $client = $this->createClient('cliente.detalle@example.test');
        $visible = $this->createReward($this->businessA->id);
        $inactive = $this->createReward($this->businessA->id, ['estado' => false]);
        $exhausted = $this->createReward($this->businessA->id, ['cantidad_disponible' => 0]);
        $suspendedBusiness = Business::query()->create(['nombre' => 'Negocio Suspendido', 'estado' => false, 'fecha_registro' => now()]);
        $fromSuspended = $this->createReward($suspendedBusiness->id);

        Sanctum::actingAs($client);

        $this->getJson('/api/rewards/'.$visible->id)
            ->assertOk()
            ->assertJsonPath('data.id', $visible->id)
            ->assertJsonPath('data.negocio_nombre', 'Negocio A');

        foreach ([$inactive, $exhausted, $fromSuspended] as $hidden) {
            $this->getJson('/api/rewards/'.$hidden->id)->assertNotFound();
        }
        $this->getJson('/api/rewards/999999')->assertNotFound();

        Sanctum::actingAs($this->createBusinessAdmin('admin.detalle@example.test', $this->businessB->id));
        $this->getJson('/api/rewards/'.$visible->id)->assertForbidden();
        $this->getJson('/api/rewards/'.$inactive->id)->assertForbidden();
    }

    public function test_cashier_sees_who_redeemed_the_qr(): void
    {
        $client = $this->createClient('cliente.cajero@example.test');
        $qr = QrCode::query()->create([
            'negocio_id' => $this->businessA->id,
            'token' => 'TOKEN-QR-CAJERO-1',
            'puntos' => 40,
            'estado' => 'ACTIVO',
            'fecha_creacion' => now(),
            'fecha_expiracion' => now()->addSeconds(30),
        ]);
        $admin = $this->createBusinessAdmin('admin.cajero@example.test', $this->businessA->id);

        Sanctum::actingAs($admin);
        $this->getJson('/api/qr/'.$qr->id)
            ->assertOk()
            ->assertJsonPath('data.estado', 'ACTIVO')
            ->assertJsonPath('data.usuario_nombre', null);

        Sanctum::actingAs($client);
        $this->postJson('/api/qr/redeem', ['token' => $qr->token])->assertCreated();

        Sanctum::actingAs($admin);
        $this->getJson('/api/qr/'.$qr->id)
            ->assertOk()
            ->assertJsonPath('data.estado', 'UTILIZADO')
            ->assertJsonPath('data.puntos', 40)
            ->assertJsonPath('data.usuario_nombre', $client->nombre);
    }

    private function createClient(string $correo): User
    {
        return $this->verified(User::query()->create([
            'nombre' => 'Cliente '.strtok($correo, '@'),
            'correo' => $correo,
            'password' => 'Password123',
            'rol_id' => $this->clienteRole->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]));
    }

    private function createBusinessAdmin(string $correo, int $businessId): User
    {
        return User::query()->create([
            'nombre' => 'Admin '.$businessId,
            'correo' => $correo,
            'password' => 'Password123',
            'rol_id' => $this->adminNegocioRole->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    private function createReward(int $businessId, array $overrides = []): Reward
    {
        return Reward::query()->create(array_merge([
            'negocio_id' => $businessId,
            'nombre' => 'Recompensa',
            'descripcion' => null,
            'puntos_requeridos' => 10,
            'cantidad_disponible' => 5,
            'estado' => true,
        ], $overrides));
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
