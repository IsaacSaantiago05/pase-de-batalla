<?php

namespace Tests\Feature\Island;

use App\Models\Business;
use App\Models\IslandElement;
use App\Models\PointMovement;
use App\Models\QrCode;
use App\Models\Role;
use App\Models\User;
use App\Models\UserIslandElement;
use App\Notifications\GiftPieceEarned;
use App\Services\AccountDeletionService;
use App\Services\BusinessLifecycleService;
use App\Services\GiftPieceService;
use Database\Seeders\BattlePassTierSeeder;
use Database\Seeders\IslandElementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Piezas de la isla que regalan los negocios: el negocio elige una, el cliente la recibe la primera vez que gana
 * puntos ahi (o al elegirla, si ya habia ganado antes) y cada pieza es de un solo negocio.
 */
class GiftPieceTest extends TestCase
{
    use RefreshDatabase;

    private Role $clientRole;
    private Role $businessAdminRole;
    private Role $generalRole;
    private Business $tacos;
    private Business $bakery;
    private IslandElement $panda;
    private IslandElement $fox;
    private IslandElement $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BattlePassTierSeeder::class);

        $this->clientRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->businessAdminRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->generalRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->tacos = Business::query()->create(['nombre' => 'Tacos de Prueba', 'estado' => true, 'fecha_registro' => now()]);
        $this->bakery = Business::query()->create(['nombre' => 'Panadería de Prueba', 'estado' => true, 'fecha_registro' => now()]);

        $this->tree = $this->element('Árbol', 'Tree_1', false);
        $this->panda = $this->element('Panda', 'Pet_Panda', true);
        $this->fox = $this->element('Zorro', 'Pet_Fox', true);
    }

    public function test_seeder_adds_the_gift_pets_without_touching_the_level_pieces(): void
    {
        IslandElement::query()->delete();

        $this->seed(IslandElementSeeder::class);
        // Se puede correr de nuevo sin duplicar nada.
        $this->seed(IslandElementSeeder::class);

        $this->assertSame(count(IslandElementSeeder::PIEZAS), IslandElement::query()->where('es_regalo', false)->count());
        $this->assertSame(24, IslandElement::query()->where('es_regalo', true)->count());
        $this->assertSame(24, IslandElement::query()->where('es_regalo', true)->where('categoria', 'MASCOTA')->where('recurso', 'like', 'Pet_%')->count());
        // Ningun nombre se repite entre las piezas por nivel y las de regalo.
        $this->assertSame(IslandElement::query()->count(), IslandElement::query()->distinct()->count('nombre'));
    }

    public function test_business_admin_sees_the_pieces_it_can_choose_and_picks_one(): void
    {
        Sanctum::actingAs($this->businessAdmin($this->tacos, 'tacos.regalo@example.com'));

        $this->getJson("/api/businesses/{$this->tacos->id}/gift-piece")
            ->assertOk()
            ->assertJsonPath('data.pieza', null)
            ->assertJsonCount(2, 'data.opciones')
            ->assertJsonPath('data.opciones.0.nombre', 'Panda')
            ->assertJsonPath('data.opciones.0.recurso', 'Pet_Panda')
            ->assertJsonPath('data.clientes_pendientes', 0)
            ->assertJsonPath('data.clientes_con_regalo', 0);

        $this->putJson("/api/businesses/{$this->tacos->id}/gift-piece", ['elemento_id' => $this->panda->id])
            ->assertOk()
            ->assertJsonPath('message', 'Pieza de regalo guardada.')
            ->assertJsonPath('data.pieza.id', $this->panda->id)
            ->assertJsonPath('data.entregadas', 0);

        $this->assertSame($this->panda->id, $this->tacos->fresh()->elemento_regalo_id);
    }

    public function test_each_gift_piece_belongs_to_a_single_business(): void
    {
        $this->app->make(GiftPieceService::class)->choose($this->tacos, $this->panda->id);

        Sanctum::actingAs($this->businessAdmin($this->bakery, 'pan.regalo@example.com'));

        // La pieza del otro negocio ya no aparece entre las que puede elegir, y no se puede elegir a la fuerza.
        $this->getJson("/api/businesses/{$this->bakery->id}/gift-piece")
            ->assertOk()
            ->assertJsonCount(1, 'data.opciones')
            ->assertJsonPath('data.opciones.0.id', $this->fox->id);

        $this->putJson("/api/businesses/{$this->bakery->id}/gift-piece", ['elemento_id' => $this->panda->id])
            ->assertStatus(422)
            ->assertJsonPath('message', GiftPieceService::TAKEN_MESSAGE);

        $this->assertNull($this->bakery->fresh()->elemento_regalo_id);
    }

    public function test_only_gift_pieces_can_be_chosen_and_only_for_the_own_business(): void
    {
        Sanctum::actingAs($this->businessAdmin($this->tacos, 'tacos.limites@example.com'));

        // Una pieza que se gana por nivel no se puede regalar.
        $this->putJson("/api/businesses/{$this->tacos->id}/gift-piece", ['elemento_id' => $this->tree->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Esa pieza no se puede regalar.');

        $this->putJson("/api/businesses/{$this->tacos->id}/gift-piece", [])
            ->assertStatus(422)
            ->assertJsonPath('errors.elemento_id.0', 'Elige la pieza que vas a regalar.');

        // Ni ver ni cambiar la de otro negocio.
        $this->getJson("/api/businesses/{$this->bakery->id}/gift-piece")->assertStatus(403);
        $this->putJson("/api/businesses/{$this->bakery->id}/gift-piece", ['elemento_id' => $this->fox->id])->assertStatus(403);

        $this->assertNull($this->tacos->fresh()->elemento_regalo_id);
        $this->assertNull($this->bakery->fresh()->elemento_regalo_id);
    }

    public function test_clients_cannot_reach_the_gift_piece_settings(): void
    {
        Sanctum::actingAs($this->client('cliente.panel@example.com'));

        $this->getJson("/api/businesses/{$this->tacos->id}/gift-piece")->assertStatus(403);
        $this->putJson("/api/businesses/{$this->tacos->id}/gift-piece", ['elemento_id' => $this->panda->id])->assertStatus(403);
    }

    public function test_client_gets_the_gift_piece_the_first_time_it_earns_points_at_the_business(): void
    {
        $this->app->make(GiftPieceService::class)->choose($this->tacos, $this->panda->id);
        $client = $this->client('primera.compra@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'REGALO-1')->token])
            ->assertCreated()
            ->assertJsonPath('data.movimiento.cantidad', 20)
            ->assertJsonPath('data.pieza_regalo.id', $this->panda->id)
            ->assertJsonPath('data.pieza_regalo.nombre', 'Panda')
            ->assertJsonPath('data.pieza_regalo.recurso', 'Pet_Panda')
            ->assertJsonPath('data.pieza_regalo.negocio_nombre', 'Tacos de Prueba');

        $this->assertDatabaseHas('usuario_elementos', ['usuario_id' => $client->id, 'elemento_id' => $this->panda->id, 'negocio_id' => $this->tacos->id]);

        $notice = $client->notifications()->sole();
        $this->assertSame(GiftPieceEarned::class, $notice->type);
        $this->assertSame(GiftPieceEarned::TYPE, $notice->data['tipo']);
        $this->assertSame('Tacos de Prueba te regaló «Panda» por tu compra. Ya puedes ponerla en tu isla.', $notice->data['mensaje']);

        // En la segunda compra ya no hay regalo ni aviso nuevo.
        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'REGALO-2')->token])
            ->assertCreated()
            ->assertJsonPath('data.pieza_regalo', null);

        $this->assertSame(1, UserIslandElement::query()->where('usuario_id', $client->id)->count());
        $this->assertSame(1, $client->notifications()->count());

        // Y la puede poner en su isla como cualquier otra pieza.
        $this->postJson('/api/island/layout', ['elemento_id' => $this->panda->id, 'posicion_x' => 0, 'posicion_y' => 0])->assertCreated();
    }

    public function test_no_gift_when_the_business_has_not_chosen_a_piece(): void
    {
        $client = $this->client('sin.regalo@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'SIN-REGALO')->token])
            ->assertCreated()
            ->assertJsonPath('data.pieza_regalo', null);

        $this->assertSame(0, UserIslandElement::query()->count());
        $this->assertSame(0, $client->notifications()->count());
    }

    public function test_choosing_the_piece_gives_it_to_clients_who_had_already_earned_points_there(): void
    {
        $buyer = $this->client('ya.compro@example.com');
        $otherBuyer = $this->client('compro.en.otro@example.com');
        $adjusted = $this->client('solo.ajuste@example.com');
        $gone = $this->client('se.fue@example.com');

        $this->earned($buyer, $this->tacos);
        $this->earned($otherBuyer, $this->bakery);
        $this->earned($gone, $this->tacos);
        // Un ajuste manual no es una compra.
        PointMovement::query()->create(['usuario_id' => $adjusted->id, 'negocio_id' => $this->tacos->id, 'cantidad' => 50, 'tipo' => 'AJUSTE', 'motivo' => 'Cortesía', 'fecha' => now()]);
        $this->app->make(AccountDeletionService::class)->delete($gone);

        Sanctum::actingAs($this->businessAdmin($this->tacos, 'tacos.retro@example.com'));

        $this->getJson("/api/businesses/{$this->tacos->id}/gift-piece")->assertOk()->assertJsonPath('data.clientes_pendientes', 1);

        $this->putJson("/api/businesses/{$this->tacos->id}/gift-piece", ['elemento_id' => $this->panda->id])
            ->assertOk()
            ->assertJsonPath('message', 'Pieza de regalo guardada. La recibió 1 cliente que ya había comprado en el negocio.')
            ->assertJsonPath('data.entregadas', 1)
            ->assertJsonPath('data.clientes_pendientes', 0)
            ->assertJsonPath('data.clientes_con_regalo', 1);

        $this->assertSame([$buyer->id], UserIslandElement::query()->pluck('usuario_id')->all());
        $this->assertSame('Tacos de Prueba te regaló «Panda» por ser su cliente. Ya puedes ponerla en tu isla.', $buyer->notifications()->sole()->data['mensaje']);
        $this->assertSame(0, $otherBuyer->notifications()->count());

        // Ya la tiene: su siguiente compra no le da otra.
        Sanctum::actingAs($buyer);
        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'RETRO-1')->token])->assertCreated()->assertJsonPath('data.pieza_regalo', null);
    }

    public function test_the_gift_piece_cannot_be_changed_once_chosen(): void
    {
        $service = $this->app->make(GiftPieceService::class);
        $url = "/api/businesses/{$this->tacos->id}/gift-piece";

        Sanctum::actingAs($this->businessAdmin($this->tacos, 'tacos.definitivo@example.com'));
        $this->putJson($url, ['elemento_id' => $this->panda->id])->assertOk();

        // Ya eligio: no se le ofrecen mas opciones y no acepta otra pieza, ni la misma otra vez.
        $this->getJson($url)->assertOk()->assertJsonPath('data.pieza.id', $this->panda->id)->assertJsonCount(0, 'data.opciones');

        foreach ([$this->fox->id, $this->panda->id] as $id) {
            $this->putJson($url, ['elemento_id' => $id])->assertStatus(422)->assertJsonPath('message', GiftPieceService::LOCKED_MESSAGE);
        }

        // Tampoco la cambia el administrador general.
        Sanctum::actingAs($this->general('general.definitivo@example.com'));
        $this->putJson($url, ['elemento_id' => $this->fox->id])->assertStatus(422)->assertJsonPath('message', GiftPieceService::LOCKED_MESSAGE);

        // Ni estando suspendido: el aviso sigue siendo que ya eligio.
        $this->tacos->update(['estado' => false]);
        $this->putJson($url, ['elemento_id' => $this->fox->id])->assertStatus(422)->assertJsonPath('message', GiftPieceService::LOCKED_MESSAGE);
        $this->tacos->update(['estado' => true]);

        $this->assertSame($this->panda->id, $this->tacos->fresh()->elemento_regalo_id);
        // El zorro sigue libre para otro negocio.
        $this->assertSame([$this->fox->id], $service->options($this->bakery)->pluck('id')->all());

        // Los clientes reciben el panda con su primera compra; las siguientes no dan otro regalo.
        $client = $this->client('cliente.definitivo@example.com');
        Sanctum::actingAs($client);
        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'DEFINITIVO-1')->token])->assertCreated()->assertJsonPath('data.pieza_regalo.id', $this->panda->id);
        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'DEFINITIVO-2')->token])->assertCreated()->assertJsonPath('data.pieza_regalo', null);
        $this->assertSame([$this->panda->id], UserIslandElement::query()->where('usuario_id', $client->id)->pluck('elemento_id')->all());
    }

    public function test_catalog_shows_gift_pieces_the_client_has_or_can_still_earn(): void
    {
        $service = $this->app->make(GiftPieceService::class);
        $service->choose($this->tacos, $this->panda->id);
        $client = $this->client('catalogo.regalos@example.com');
        Sanctum::actingAs($client);

        // El zorro no lo regala nadie: no aparece. El panda se gana comprando en los tacos.
        $catalog = $this->getJson('/api/island/catalog')->assertOk()->json('data.elementos');
        $this->assertSame(['Árbol', 'Panda'], array_column($catalog, 'nombre'));
        $this->assertFalse($catalog[0]['es_regalo']);
        $this->assertSame(1, $catalog[0]['nivel_requerido']);
        $this->assertNull($catalog[0]['negocio_id']);
        $this->assertTrue($catalog[1]['es_regalo']);
        $this->assertSame('BLOQUEADO', $catalog[1]['estado_usuario']);
        $this->assertNull($catalog[1]['nivel_requerido']);
        $this->assertSame($this->tacos->id, $catalog[1]['negocio_id']);
        $this->assertSame('Tacos de Prueba', $catalog[1]['negocio_nombre']);

        // No se desbloquea a mano, aunque le alcance el nivel.
        $this->postJson('/api/island/unlock', ['elemento_id' => $this->panda->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Esta pieza es un regalo: se gana comprando en el negocio que la regala.');

        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'CATALOGO-1')->token])->assertCreated();

        // Ya la tiene. Otro negocio empieza a regalar el zorro: se le ofrece como pieza por ganar.
        $service->choose($this->bakery, $this->fox->id);
        $catalog = $this->getJson('/api/island/catalog')->assertOk()->json('data.elementos');
        $this->assertSame(['Árbol', 'Panda', 'Zorro'], array_column($catalog, 'nombre'));
        $this->assertSame('DESBLOQUEADO', $catalog[1]['estado_usuario']);
        $this->assertSame('Tacos de Prueba', $catalog[1]['negocio_nombre']);
        $this->assertSame('BLOQUEADO', $catalog[2]['estado_usuario']);
        $this->assertSame('Panadería de Prueba', $catalog[2]['negocio_nombre']);

        // Otro cliente ve las dos como piezas por ganar.
        Sanctum::actingAs($this->client('catalogo.otro@example.com'));
        $catalog = $this->getJson('/api/island/catalog')->json('data.elementos');
        $this->assertSame(['Árbol', 'Panda', 'Zorro'], array_column($catalog, 'nombre'));
        $this->assertSame(['BLOQUEADO', 'BLOQUEADO'], [$catalog[1]['estado_usuario'], $catalog[2]['estado_usuario']]);
    }

    public function test_suspended_business_gives_no_gift_but_its_clients_keep_theirs(): void
    {
        $service = $this->app->make(GiftPieceService::class);
        $service->choose($this->tacos, $this->panda->id);

        $owner = $this->client('conserva.regalo@example.com');
        Sanctum::actingAs($owner);
        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'SUSPENDIDO-1')->token])->assertCreated();

        $waiting = $this->client('sin.suerte@example.com');
        $this->earned($waiting, $this->bakery);
        $this->bakery->update(['estado' => false]);
        $this->tacos->update(['estado' => false]);

        // Quien ya la tiene la conserva y la sigue viendo en su catalogo.
        $catalog = $this->getJson('/api/island/catalog')->json('data.elementos');
        $this->assertSame(['Árbol', 'Panda'], array_column($catalog, 'nombre'));
        $this->assertSame('DESBLOQUEADO', $catalog[1]['estado_usuario']);

        // Nadie nuevo la puede ganar: no se ofrece en el catalogo ni se entrega.
        Sanctum::actingAs($waiting);
        $this->assertSame(['Árbol'], array_column($this->getJson('/api/island/catalog')->json('data.elementos'), 'nombre'));
        $this->assertNull($service->grantAfterPurchase($waiting, $this->tacos->id));

        // Y un negocio suspendido no puede elegir pieza (se la daria a quien ya compro ahi).
        Sanctum::actingAs($this->general('general.regalo@example.com'));
        $this->putJson("/api/businesses/{$this->bakery->id}/gift-piece", ['elemento_id' => $this->fox->id])
            ->assertStatus(422)
            ->assertJsonPath('message', GiftPieceService::SUSPENDED_MESSAGE);
        $this->assertSame(0, UserIslandElement::query()->where('usuario_id', $waiting->id)->count());
    }

    public function test_retired_business_keeps_its_piece_reserved_only_when_a_client_already_has_it(): void
    {
        $service = $this->app->make(GiftPieceService::class);
        $lifecycle = $this->app->make(BusinessLifecycleService::class);
        $general = $this->general('general.baja.regalo@example.com');
        $koala = $this->element('Koala', 'Pet_Koala', true);
        $empty = Business::query()->create(['nombre' => 'Sin Historial de Prueba', 'estado' => true, 'fecha_registro' => now()]);

        $service->choose($this->tacos, $this->panda->id);
        $service->choose($this->bakery, $this->fox->id);
        $service->choose($empty, $koala->id);

        // Un cliente recibe el panda de los tacos. La panaderia solo tiene un QR que nadie canjeo.
        Sanctum::actingAs($this->client('baja.regalo@example.com'));
        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'BAJA-1')->token])->assertCreated();
        $this->qr($this->bakery, 'BAJA-2');

        $lifecycle->retire($this->tacos, 'Tacos de Prueba', null, $general);
        $lifecycle->retire($this->bakery, 'Panadería de Prueba', null, $general);
        $lifecycle->retire($empty, 'Sin Historial de Prueba', null, $general);

        // Ninguno regala ya nada; el que no tenia historial se borro entero.
        $this->assertNull($this->tacos->fresh()->elemento_regalo_id);
        $this->assertNull($this->bakery->fresh()->elemento_regalo_id);
        $this->assertNull($empty->fresh());

        // El cliente conserva su panda, con el nombre del negocio que se lo dio.
        $catalog = $this->getJson('/api/island/catalog')->json('data.elementos');
        $this->assertSame(['Árbol', 'Panda'], array_column($catalog, 'nombre'));
        $this->assertSame('DESBLOQUEADO', $catalog[1]['estado_usuario']);
        $this->assertSame('Tacos de Prueba', $catalog[1]['negocio_nombre']);

        // Para un negocio nuevo el panda sigue apartado (alguien ya lo tiene); el zorro y el koala quedaron libres.
        $new = Business::query()->create(['nombre' => 'Negocio Nuevo de Prueba', 'estado' => true, 'fecha_registro' => now()]);
        $this->assertSame(['Koala', 'Zorro'], $service->options($new)->pluck('nombre')->all());
        $service->choose($new, $this->fox->id);
        $this->assertSame($this->fox->id, $new->fresh()->elemento_regalo_id);
    }

    public function test_general_admin_can_choose_the_piece_of_any_business(): void
    {
        $buyer = $this->client('general.elige@example.com');
        $this->earned($buyer, $this->bakery);

        Sanctum::actingAs($this->general('general.elige.admin@example.com'));

        $this->putJson("/api/businesses/{$this->bakery->id}/gift-piece", ['elemento_id' => $this->fox->id])
            ->assertOk()
            ->assertJsonPath('data.pieza.nombre', 'Zorro')
            ->assertJsonPath('data.entregadas', 1);

        $this->assertDatabaseHas('usuario_elementos', ['usuario_id' => $buyer->id, 'elemento_id' => $this->fox->id, 'negocio_id' => $this->bakery->id]);
    }

    public function test_business_profile_tells_the_client_which_piece_it_gives(): void
    {
        $service = $this->app->make(GiftPieceService::class);
        $client = $this->client('perfil.regalo@example.com');
        Sanctum::actingAs($client);

        $this->getJson("/api/directory/businesses/{$this->tacos->id}")->assertOk()->assertJsonPath('data.pieza_regalo', null);
        // La lista de negocios no lleva este dato.
        $this->assertArrayNotHasKey('pieza_regalo', $this->getJson('/api/directory/businesses')->assertOk()->json('data.0'));

        $service->choose($this->tacos, $this->panda->id);

        $this->getJson("/api/directory/businesses/{$this->tacos->id}")
            ->assertOk()
            ->assertJsonPath('data.pieza_regalo.nombre', 'Panda')
            ->assertJsonPath('data.pieza_regalo.recurso', 'Pet_Panda')
            ->assertJsonPath('data.pieza_regalo.recibida', false);

        $this->postJson('/api/qr/redeem', ['token' => $this->qr($this->tacos, 'PERFIL-1')->token])->assertCreated();

        $this->getJson("/api/directory/businesses/{$this->tacos->id}")
            ->assertOk()
            ->assertJsonPath('data.pieza_regalo.nombre', 'Panda')
            ->assertJsonPath('data.pieza_regalo.recibida', true);
    }

    private function element(string $name, string $resource, bool $gift): IslandElement
    {
        return IslandElement::query()->create([
            'nombre' => $name,
            'categoria' => $gift ? 'MASCOTA' : 'DECORACION',
            'descripcion' => null,
            'recurso' => $resource,
            'nivel_requerido' => 1,
            'es_regalo' => $gift,
            'estado' => true,
        ]);
    }

    private function client(string $email): User
    {
        return User::query()->create([
            'nombre' => 'Cliente Regalo',
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $this->clientRole->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    private function businessAdmin(Business $business, string $email): User
    {
        return User::query()->create([
            'nombre' => 'Admin Negocio',
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $this->businessAdminRole->id,
            'negocio_id' => $business->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    private function general(string $email): User
    {
        return User::query()->create([
            'nombre' => 'Admin General',
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $this->generalRole->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    private function qr(Business $business, string $token): QrCode
    {
        return QrCode::query()->create([
            'negocio_id' => $business->id,
            'token' => 'TOKEN-'.$token,
            'puntos' => 20,
            'estado' => 'ACTIVO',
            'fecha_creacion' => now(),
        ]);
    }

    /** El cliente ya habia ganado puntos en el negocio con un QR, antes de que el negocio eligiera su pieza. */
    private function earned(User $client, Business $business): void
    {
        PointMovement::query()->create([
            'usuario_id' => $client->id,
            'negocio_id' => $business->id,
            'cantidad' => 20,
            'tipo' => 'GANANCIA',
            'fecha' => now(),
        ]);
    }
}
