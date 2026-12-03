<?php

namespace Tests\Feature\Island;

use App\Models\BattlePassTier;
use App\Models\IslandConfiguration;
use App\Models\IslandElement;
use App\Models\PointMovement;
use App\Models\Role;
use App\Models\User;
use App\Support\IslandGrid;
use Database\Seeders\BattlePassTierSeeder;
use Database\Seeders\IslandElementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IslandFlowTest extends TestCase
{
    use RefreshDatabase;

    // Puntos ganados con los que se alcanza el nivel 5 del pase (ver App\Support\LevelCurve).
    private const LEVEL_FIVE_POINTS = 103;

    private Role $clienteRole;
    private Role $adminRole;
    private IslandElement $elementLevelOne;
    private IslandElement $elementLevelFive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BattlePassTierSeeder::class);

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);

        $this->elementLevelOne = IslandElement::query()->create([
            'nombre' => 'Casa de Madera',
            'categoria' => 'ESTRUCTURA',
            'descripcion' => 'Elemento inicial',
            'recurso' => null,
            'nivel_requerido' => 1,
            'estado' => true,
        ]);

        $this->elementLevelFive = IslandElement::query()->create([
            'nombre' => 'Mascota Lince',
            'categoria' => 'MASCOTA',
            'descripcion' => 'Elemento avanzado',
            'recurso' => null,
            'nivel_requerido' => 5,
            'estado' => true,
        ]);
    }

    public function test_client_can_view_catalog_with_available_and_locked_items(): void
    {
        // Recien registrado: nivel 1 sin haber ganado puntos.
        Sanctum::actingAs($this->createClient('island.catalog@example.com'));

        $response = $this->getJson('/api/island/catalog');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.elementos.0.estado_usuario', 'DISPONIBLE')
            ->assertJsonPath('data.elementos.1.nivel_requerido', 5)
            ->assertJsonPath('data.elementos.1.estado_usuario', 'BLOQUEADO');
    }

    public function test_client_can_unlock_available_item_and_place_it(): void
    {
        $client = $this->createClient('island.unlock@example.com', self::LEVEL_FIVE_POINTS);
        Sanctum::actingAs($client);

        $unlockResponse = $this->postJson('/api/island/unlock', [
            'elemento_id' => $this->elementLevelFive->id,
        ]);

        $unlockResponse
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.elemento_id', $this->elementLevelFive->id);

        $placeResponse = $this->postJson('/api/island/layout', [
            'elemento_id' => $this->elementLevelFive->id,
            'posicion_x' => 1,
            'posicion_y' => -2,
            'rotacion' => 3,
        ]);

        $placeResponse
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pieza guardada en tu isla.')
            ->assertJsonPath('data.elemento_id', $this->elementLevelFive->id)
            ->assertJsonPath('data.posicion_x', 1)
            ->assertJsonPath('data.posicion_y', -2)
            ->assertJsonPath('data.rotacion', 3);

        $layoutResponse = $this->getJson('/api/island/layout');
        $layoutResponse
            ->assertOk()
            ->assertJsonPath('data.items.0.elemento_id', $this->elementLevelFive->id)
            ->assertJsonPath('data.items.0.rotacion', 3)
            ->assertJsonPath('data.isla.nivel', 5)
            ->assertJsonPath('data.isla.etapa', 'INICIAL');
    }

    public function test_the_island_grows_with_each_badge_of_the_battle_pass(): void
    {
        $expected = [
            1 => ['INICIAL', 3.2, 37],
            9 => ['INICIAL', 3.2, 37],
            10 => ['BRONCE', 3.7, 45],
            50 => ['PLATA', 4.3, 61],
            100 => ['ORO', 4.8, 69],
            150 => ['DIAMANTE', 5.4, 97],
        ];

        foreach ($expected as $level => [$stage, $radius, $cells]) {
            $client = $this->createClient("island.stage.$level@example.com", $this->pointsForLevel($level));
            Sanctum::actingAs($client);

            $this->getJson('/api/island/layout')
                ->assertOk()
                ->assertJsonPath('data.isla.nivel', $level)
                ->assertJsonPath('data.isla.etapa', $stage)
                ->assertJsonPath('data.isla.radio', $radius)
                ->assertJsonPath('data.isla.casillas', $cells);
        }

        // La casilla (3, 2) queda fuera de la isla inicial y entra con la de bronce.
        $this->assertFalse(IslandGrid::contains(3, 2, 9));
        $this->assertTrue(IslandGrid::contains(3, 2, 10));
    }

    public function test_pieces_only_go_on_free_cells_inside_the_island(): void
    {
        $client = $this->createClient('island.cells@example.com', self::LEVEL_FIVE_POINTS);
        Sanctum::actingAs($client);
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelOne->id])->assertCreated();
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelFive->id])->assertCreated();

        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelOne->id, 'posicion_x' => 0, 'posicion_y' => 0])
            ->assertCreated()
            ->assertJsonPath('data.rotacion', 0);

        // Casilla ocupada por otra pieza.
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelFive->id, 'posicion_x' => 0, 'posicion_y' => 0])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Esa casilla ya tiene otra pieza.');

        // Fuera de la isla de su nivel (radio 3.2) y fuera de cualquier isla.
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelFive->id, 'posicion_x' => 3, 'posicion_y' => 2])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Esa casilla está fuera de tu isla.');
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelFive->id, 'posicion_x' => 120, 'posicion_y' => 240])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Esa casilla está fuera de tu isla.');

        // Casillas con decimales o giros que no son cuartos de vuelta.
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelFive->id, 'posicion_x' => 1.5, 'posicion_y' => 0])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La casilla no es válida.');
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelFive->id, 'posicion_x' => 1, 'posicion_y' => 0, 'rotacion' => 5])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El giro de la pieza no es válido.');

        // La misma pieza se puede mover o girar en su propia casilla.
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelOne->id, 'posicion_x' => 0, 'posicion_y' => 0, 'rotacion' => 2])
            ->assertCreated()
            ->assertJsonPath('data.rotacion', 2);
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelOne->id, 'posicion_x' => -1, 'posicion_y' => 1])
            ->assertCreated();

        // Y la casilla que dejo libre ya acepta otra pieza.
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelFive->id, 'posicion_x' => 0, 'posicion_y' => 0])
            ->assertCreated();

        $this->assertSame(2, IslandConfiguration::query()->where('usuario_id', $client->id)->count());
    }

    public function test_a_piece_can_go_back_to_the_inventory(): void
    {
        $client = $this->createClient('island.remove@example.com');
        Sanctum::actingAs($client);
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelOne->id])->assertCreated();
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelOne->id, 'posicion_x' => 2, 'posicion_y' => 1])
            ->assertCreated();

        $this->deleteJson("/api/island/layout/{$this->elementLevelOne->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Pieza guardada en tu inventario.');

        $this->getJson('/api/island/layout')->assertOk()->assertJsonCount(0, 'data.items');
        // Sigue desbloqueada.
        $this->getJson('/api/island/catalog')->assertJsonPath('data.elementos.0.estado_usuario', 'DESBLOQUEADO');

        // Quitar algo que no estaba en la isla no falla, y no toca las piezas de otros clientes.
        $other = $this->createClient('island.remove.other@example.com');
        Sanctum::actingAs($other);
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelOne->id])->assertCreated();
        $this->postJson('/api/island/layout', ['elemento_id' => $this->elementLevelOne->id, 'posicion_x' => 0, 'posicion_y' => 0])
            ->assertCreated();

        Sanctum::actingAs($client);
        $this->deleteJson("/api/island/layout/{$this->elementLevelOne->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Esa pieza no estaba en tu isla.');
        $this->assertSame(1, IslandConfiguration::query()->where('usuario_id', $other->id)->count());
    }

    public function test_the_catalog_seeder_fills_every_level_band_and_keeps_existing_unlocks(): void
    {
        // Las tres piezas originales, sin modelo, y un cliente que ya habia desbloqueado el arbol.
        IslandElement::query()->delete();
        $tree = IslandElement::query()->create(['nombre' => 'Arbol', 'categoria' => 'DECORACION', 'nivel_requerido' => 1, 'estado' => true]);
        IslandElement::query()->create(['nombre' => 'Perro', 'categoria' => 'MASCOTA', 'nivel_requerido' => 5, 'estado' => true]);
        $client = $this->createClient('island.seed@example.com');
        Sanctum::actingAs($client);
        $this->postJson('/api/island/unlock', ['elemento_id' => $tree->id])->assertCreated();

        $this->seed(IslandElementSeeder::class);
        $this->seed(IslandElementSeeder::class);

        // Una fila por pieza aunque se corra dos veces, y el arbol original es el mismo (con su modelo).
        $this->assertSame(count(IslandElementSeeder::PIEZAS) + count(IslandElementSeeder::REGALOS), IslandElement::query()->count());
        $this->assertSame('Árbol', $tree->fresh()->nombre);
        $this->assertSame('Tree_1', $tree->fresh()->recurso);
        $this->assertDatabaseHas('usuario_elementos', ['usuario_id' => $client->id, 'elemento_id' => $tree->id]);

        $resources = IslandElement::query()->pluck('recurso')->all();
        $this->assertSame($resources, array_values(array_unique($resources)));
        $this->assertSame(5, IslandElement::query()->distinct()->count('categoria'));

        // Hay piezas nuevas en cada tramo del pase y cada insignia trae una (las de regalo no van por nivel).
        $byLevel = fn () => IslandElement::query()->where('es_regalo', false);
        foreach ([[1, 9], [10, 49], [50, 99], [100, 149]] as [$from, $to]) {
            $this->assertGreaterThanOrEqual(5, $byLevel()->whereBetween('nivel_requerido', [$from, $to])->count());
        }
        foreach ([10, 50, 100, 150] as $badgeLevel) {
            $this->assertTrue($byLevel()->where('nivel_requerido', $badgeLevel)->exists());
        }

        // Siempre caben todas las piezas desbloqueadas en la isla de ese nivel.
        foreach ([9, 49, 99, 149, 150] as $level) {
            $this->assertLessThan(IslandGrid::cellCount($level), $byLevel()->where('nivel_requerido', '<=', $level)->count());
        }
    }

    public function test_client_cannot_unlock_item_without_required_level(): void
    {
        // Un punto menos de lo que pide el nivel 5: sigue en el nivel 4.
        $client = $this->createClient('island.locked@example.com', self::LEVEL_FIVE_POINTS - 1);
        Sanctum::actingAs($client);

        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelFive->id])
            ->assertStatus(422);

        // Lo del nivel 1 esta disponible desde el registro.
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelOne->id])
            ->assertSuccessful();
    }

    public function test_client_cannot_place_item_without_unlocking_first(): void
    {
        $client = $this->createClient('island.place.locked@example.com', self::LEVEL_FIVE_POINTS);
        Sanctum::actingAs($client);

        $response = $this->postJson('/api/island/layout', [
            'elemento_id' => $this->elementLevelFive->id,
            'posicion_x' => 10,
            'posicion_y' => 20,
        ]);

        $response->assertStatus(422);
    }

    public function test_non_client_cannot_access_island_endpoints(): void
    {
        $admin = User::query()->create([
            'nombre' => 'Admin Isla',
            'correo' => 'island.admin@example.com',
            'password' => 'Password123',
            'rol_id' => $this->adminRole->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/island/catalog');
        $response->assertStatus(403);
    }

    public function test_island_level_comes_from_earned_points_not_from_balance(): void
    {
        // Llego al nivel 5 y luego gasto casi todo: el nivel no baja.
        $spender = $this->createClient('island.spender@example.com', self::LEVEL_FIVE_POINTS);
        $this->addMovement($spender, -100, 'CANJE');

        Sanctum::actingAs($spender);
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelFive->id])
            ->assertSuccessful();

        // Los bonos del pase suben el saldo, pero no el nivel.
        $bonusOnly = $this->createClient('island.bonus@example.com', 50);
        $this->addMovement($bonusOnly, 500, 'BONO_NIVEL');

        Sanctum::actingAs($bonusOnly);
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->elementLevelFive->id])
            ->assertStatus(422);
    }

    private function createClient(string $email, int $earnedPoints = 0): User
    {
        $client = User::query()->create([
            'nombre' => 'Cliente Isla',
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $this->clienteRole->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);

        if ($earnedPoints > 0) {
            $this->addMovement($client, $earnedPoints, 'GANANCIA');
        }

        return $client;
    }

    private function pointsForLevel(int $level): int
    {
        return $level <= 1 ? 0 : (int) BattlePassTier::query()->where('nivel', $level)->value('puntos_requeridos');
    }

    private function addMovement(User $user, int $points, string $type): void
    {
        PointMovement::query()->create([
            'usuario_id' => $user->id,
            'negocio_id' => null,
            'qr_id' => null,
            'cantidad' => $points,
            'tipo' => $type,
            'fecha' => now(),
        ]);
    }
}
