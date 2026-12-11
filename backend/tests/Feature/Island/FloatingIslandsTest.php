<?php

namespace Tests\Feature\Island;

use App\Models\Business;
use App\Models\IslandElement;
use App\Models\QrCode;
use App\Models\Role;
use App\Models\User;
use App\Models\UserIslandElement;
use Database\Seeders\BattlePassTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * La isla del cliente ahora es una imagen que depende de su nivel (una cada 10 niveles) y se arma en las apps.
 * La isla 3D con piezas se quito: aqui se revisa que ya no se regalen piezas, que sus rutas no existan y que los
 * avisos viejos de "ganaste una pieza" ya no se muestren, sin borrar ningun dato.
 */
class FloatingIslandsTest extends TestCase
{
    use RefreshDatabase;

    private Role $clientRole;
    private Business $tacos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BattlePassTierSeeder::class);

        $this->clientRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->tacos = Business::query()->create(['nombre' => 'Tacos de Prueba', 'estado' => true, 'fecha_registro' => now()]);
    }

    public function test_earning_points_no_longer_gives_the_business_gift_piece(): void
    {
        // Un negocio que habia elegido su pieza de regalo antes del cambio: el dato se queda, pero ya no se entrega.
        $panda = IslandElement::query()->create([
            'nombre' => 'Panda',
            'categoria' => 'MASCOTA',
            'descripcion' => null,
            'recurso' => 'Pet_Panda',
            'nivel_requerido' => 1,
            'es_regalo' => true,
            'estado' => true,
        ]);
        $this->tacos->update(['elemento_regalo_id' => $panda->id]);

        $client = $this->client('sin.regalo@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/qr/redeem', ['token' => $this->qr('ISLAS-1')->token])
            ->assertCreated()
            ->assertJsonPath('data.movimiento.cantidad', 20)
            ->assertJsonPath('data.nivel', 1)
            ->assertJsonMissingPath('data.pieza_regalo');

        $this->assertSame(0, UserIslandElement::query()->where('usuario_id', $client->id)->count());
        $this->assertSame(0, $client->notifications()->count());
        $this->assertSame($panda->id, $this->tacos->fresh()->elemento_regalo_id);

        $this->getJson("/api/directory/businesses/{$this->tacos->id}")
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Tacos de Prueba')
            ->assertJsonMissingPath('data.pieza_regalo');
    }

    public function test_the_3d_island_and_gift_piece_routes_are_gone(): void
    {
        Sanctum::actingAs($this->client('rutas@example.com'));

        $this->getJson('/api/island/layout')->assertNotFound();
        $this->getJson('/api/island/catalog')->assertNotFound();
        $this->postJson('/api/island/unlock', ['elemento_id' => 1])->assertNotFound();
        $this->getJson("/api/businesses/{$this->tacos->id}/gift-piece")->assertNotFound();
    }

    public function test_old_gift_piece_notices_are_hidden_but_kept(): void
    {
        $client = $this->client('avisos@example.com');
        $old = $this->notice($client, 'App\Notifications\GiftPieceEarned', ['tipo' => 'PIEZA_REGALO', 'titulo' => 'Ganaste una pieza para tu isla', 'mensaje' => 'Pieza'], now()->subMinute());
        $this->notice($client, 'App\Notifications\RedemptionStatusChanged', ['tipo' => 'CANJE_CONFIRMADO', 'titulo' => 'Canje confirmado', 'mensaje' => 'Listo'], now()->subMinutes(5));
        Sanctum::actingAs($client);

        // La lista y la campana solo muestran el aviso del canje, aunque el de la pieza sea mas reciente.
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tipo', 'CANJE_CONFIRMADO');

        $this->getJson('/api/notifications/summary')
            ->assertOk()
            ->assertJsonPath('data.no_leidas', 1)
            ->assertJsonPath('data.ultima.tipo', 'CANJE_CONFIRMADO');

        $this->patchJson("/api/notifications/{$old}/read")->assertNotFound();

        // El aviso sigue guardado en la base.
        $this->assertDatabaseHas('notifications', ['id' => $old, 'type' => 'App\Notifications\GiftPieceEarned']);
    }

    private function client(string $email): User
    {
        return User::query()->create([
            'nombre' => 'Cliente Islas',
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $this->clientRole->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    private function qr(string $token): QrCode
    {
        return QrCode::query()->create([
            'negocio_id' => $this->tacos->id,
            'token' => 'TOKEN-'.$token,
            'puntos' => 20,
            'estado' => 'ACTIVO',
            'fecha_creacion' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function notice(User $user, string $type, array $data, mixed $createdAt): string
    {
        $id = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => $type,
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => json_encode($data),
            'read_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $id;
    }
}
