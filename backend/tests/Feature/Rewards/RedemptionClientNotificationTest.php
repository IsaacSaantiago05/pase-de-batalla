<?php

namespace Tests\Feature\Rewards;

use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Role;
use App\Models\User;
use App\Notifications\RedemptionStatusChanged;
use App\Services\BusinessLifecycleService;
use App\Services\PointsService;
use App\Services\RedemptionService;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * Orden fijo del canje (confirmar antes de entregar) y avisos al cliente cuando su canje cambia.
 */
class RedemptionClientNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;
    private Business $otherBusiness;
    private User $admin;
    private User $general;
    private User $client;
    private Reward $reward;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->business = Business::query()->create(['nombre' => 'Sweet Art', 'estado' => true, 'fecha_registro' => now()]);
        $this->otherBusiness = Business::query()->create(['nombre' => 'Cafe Aurora', 'estado' => true, 'fecha_registro' => now()]);
        $this->admin = $this->makeUser($this->adminNegocioRole, 'Dueña', 'dueno@example.com', $this->business->id);
        $this->general = $this->makeUser($this->adminGeneralRole, 'General', 'general@example.com');
        $this->client = $this->makeClient('María López', 'maria@example.com', 1000);
        $this->reward = $this->makeReward($this->business, 'Café gratis', 100);
    }

    public function test_redemption_must_be_confirmed_before_it_is_delivered(): void
    {
        $redemption = $this->redeem($this->client, $this->reward);
        Sanctum::actingAs($this->admin);

        $this->setStatus($redemption, 'COMPLETADO')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Primero confirma el canje antes de marcarlo como entregado.');
        $this->assertSame('PENDIENTE', $redemption->fresh()->estado);
        $this->assertSame(0, $this->client->notifications()->count());

        $this->setStatus($redemption, 'CONFIRMADO')->assertOk()->assertJsonPath('data.estado', 'CONFIRMADO');
        $this->setStatus($redemption, 'COMPLETADO')->assertOk()->assertJsonPath('data.estado', 'COMPLETADO');

        // Entregado ya no cambia.
        foreach (['CONFIRMADO', 'CANCELADO'] as $status) {
            $this->setStatus($redemption, $status)->assertStatus(422)->assertJsonPath('message', 'Transición de estado no permitida.');
        }
        $this->assertSame('COMPLETADO', $redemption->fresh()->estado);
        $this->assertSame(900, $this->balance($this->client));
    }

    public function test_redemption_can_be_cancelled_while_pending_or_confirmed_and_then_stays_cancelled(): void
    {
        $pending = $this->redeem($this->client, $this->reward);
        $confirmed = $this->redeem($this->client, $this->reward);
        Sanctum::actingAs($this->admin);

        $this->setStatus($pending, 'CANCELADO')->assertOk()->assertJsonPath('data.estado', 'CANCELADO');
        $this->setStatus($confirmed, 'CONFIRMADO')->assertOk();
        $this->setStatus($confirmed, 'CANCELADO')->assertOk()->assertJsonPath('data.estado', 'CANCELADO');
        $this->assertSame(1000, $this->balance($this->client));

        foreach (['CONFIRMADO', 'COMPLETADO'] as $status) {
            $this->setStatus($pending, $status)->assertStatus(422)->assertJsonPath('message', 'Transición de estado no permitida.');
        }
        // PENDIENTE no es un estado al que se pueda volver.
        $this->setStatus($pending, 'PENDIENTE')->assertStatus(422)->assertJsonValidationErrors('estado');
        $this->assertSame('CANCELADO', $pending->fresh()->estado);
        $this->assertSame(1000, $this->balance($this->client));
    }

    public function test_each_status_change_notifies_only_the_client_who_owns_the_redemption(): void
    {
        $otherClient = $this->makeClient('José Ruiz', 'jose@example.com', 500);
        $otherAdmin = $this->makeUser($this->adminNegocioRole, 'Otro', 'otro@example.com', $this->otherBusiness->id);
        $redemption = $this->redeem($this->client, $this->reward);
        Sanctum::actingAs($this->admin);

        $this->setStatus($redemption, 'CONFIRMADO')->assertOk()->assertJsonPath('data.negocio_nombre', 'Sweet Art');

        $this->assertSame(1, $this->client->notifications()->count());
        $confirmed = $this->client->notifications()->first()->data;
        $this->assertSame(RedemptionStatusChanged::CONFIRMED, $confirmed['tipo']);
        $this->assertSame('CANJE_CONFIRMADO', $confirmed['tipo']);
        $this->assertSame('Canje confirmado', $confirmed['titulo']);
        $this->assertSame('Sweet Art confirmó tu canje de «Café gratis». Ya puedes pasar a recoger tu recompensa; muestra tu canje en el negocio.', $confirmed['mensaje']);
        $this->assertSame($redemption->id, $confirmed['canje_id']);
        $this->assertSame($this->reward->id, $confirmed['recompensa_id']);
        $this->assertSame('Café gratis', $confirmed['recompensa_nombre']);
        $this->assertSame($this->business->id, $confirmed['negocio_id']);
        $this->assertSame('Sweet Art', $confirmed['negocio_nombre']);
        $this->assertSame(100, $confirmed['puntos']);
        $this->assertNull($confirmed['motivo']);

        // Pedir el mismo estado otra vez no cambia nada ni avisa de nuevo.
        $this->setStatus($redemption, 'CONFIRMADO')->assertOk()->assertJsonPath('data.estado', 'CONFIRMADO');
        $this->assertSame(1, $this->client->notifications()->count());

        $this->travel(1)->minutes();
        $this->setStatus($redemption, 'COMPLETADO')->assertOk();

        $this->assertSame(2, $this->client->notifications()->count());
        $delivered = $this->client->notifications()->first()->data;
        $this->assertSame('CANJE_ENTREGADO', $delivered['tipo']);
        $this->assertSame('Recompensa entregada', $delivered['titulo']);
        $this->assertSame('Recibiste «Café gratis» de Sweet Art. ¡Disfrútala!', $delivered['mensaje']);
        $this->assertSame(100, $delivered['puntos']);

        // Nadie mas recibe estos avisos: el negocio solo tiene el de "canje nuevo".
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(0, $otherAdmin->notifications()->count());
        $this->assertSame(0, $this->general->notifications()->count());
        $this->assertSame(0, $otherClient->notifications()->count());
        $this->assertSame(3, DB::table('notifications')->count());
    }

    public function test_cancelling_with_a_reason_tells_the_client_why_and_that_the_points_came_back(): void
    {
        $withReason = $this->redeem($this->client, $this->reward);
        $withoutReason = $this->redeem($this->client, $this->reward);
        $this->assertSame(800, $this->balance($this->client));
        Sanctum::actingAs($this->admin);

        $this->setStatus($withReason, 'CANCELADO', 'Se nos acabó el producto')
            ->assertOk()
            ->assertJsonPath('data.estado', 'CANCELADO')
            ->assertJsonPath('data.motivo_cancelacion', 'Se nos acabó el producto');

        $this->assertSame('Se nos acabó el producto', $withReason->fresh()->motivo_cancelacion);
        $this->assertSame(900, $this->balance($this->client));

        $notice = $this->client->notifications()->first()->data;
        $this->assertSame('CANJE_CANCELADO', $notice['tipo']);
        $this->assertSame('Canje cancelado', $notice['titulo']);
        $this->assertSame('Sweet Art canceló tu canje de «Café gratis». Te devolvimos 100 puntos. Motivo: Se nos acabó el producto.', $notice['mensaje']);
        $this->assertSame('Se nos acabó el producto', $notice['motivo']);
        $this->assertSame(100, $notice['puntos']);

        // La devolucion tambien dice de que canje viene y por que; sigue sin contar como puntos ganados.
        $refund = PointMovement::query()->where('usuario_id', $this->client->id)->where('tipo', 'AJUSTE')->sole();
        $this->assertSame('Devolución: canje de «Café gratis» cancelado por Sweet Art: Se nos acabó el producto', $refund->motivo);
        $this->assertNull($refund->otorgado_por);
        $this->assertSame(1000, app(PointsService::class)->getUserEarnedPoints($this->client));

        // Sin motivo (o solo con espacios), el aviso no lo menciona. Tambien avisa si cancela el administrador general.
        $this->travel(1)->minutes();
        Sanctum::actingAs($this->general);
        $this->setStatus($withoutReason, 'CANCELADO', '   ')->assertOk()->assertJsonPath('data.motivo_cancelacion', null);

        $this->assertNull($withoutReason->fresh()->motivo_cancelacion);
        $plain = $this->client->notifications()->first()->data;
        $this->assertSame('Sweet Art canceló tu canje de «Café gratis». Te devolvimos 100 puntos.', $plain['mensaje']);
        $this->assertNull($plain['motivo']);
        $this->assertSame(
            'Devolución: canje de «Café gratis» cancelado por Sweet Art',
            PointMovement::query()->where('usuario_id', $this->client->id)->where('tipo', 'AJUSTE')->latest('id')->value('motivo'),
        );
        $this->assertSame(1000, $this->balance($this->client));
        $this->assertSame(2, $this->client->notifications()->count());

        // El cliente lo ve en "Mis canjes".
        Sanctum::actingAs($this->client);
        $mine = collect($this->getJson('/api/redemptions/my')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame('Se nos acabó el producto', $mine[$withReason->id]['motivo_cancelacion']);
        $this->assertNull($mine[$withoutReason->id]['motivo_cancelacion']);
        $this->assertSame('Sweet Art', $mine[$withReason->id]['negocio_nombre']);
    }

    public function test_a_reason_is_only_accepted_when_cancelling(): void
    {
        $redemption = $this->redeem($this->client, $this->reward);
        Sanctum::actingAs($this->admin);

        $this->setStatus($redemption, 'CONFIRMADO', 'No aplica')
            ->assertStatus(422)
            ->assertJsonPath('errors.motivo.0', 'El motivo solo se puede indicar al cancelar un canje.');
        $this->setStatus($redemption, 'CANCELADO', str_repeat('a', 256))
            ->assertStatus(422)
            ->assertJsonPath('errors.motivo.0', 'El motivo no puede tener más de 255 caracteres.');

        $this->assertSame('PENDIENTE', $redemption->fresh()->estado);
        $this->assertSame(900, $this->balance($this->client));
        $this->assertSame(0, $this->client->notifications()->count());

        // El servicio tampoco lo acepta por si mismo.
        try {
            app(RedemptionService::class)->updateStatus($this->admin, $redemption->id, 'CONFIRMADO', 'No aplica');
            $this->fail('El motivo solo vale al cancelar.');
        } catch (RuntimeException $exception) {
            $this->assertSame('El motivo solo se puede indicar al cancelar un canje.', $exception->getMessage());
        }

        // Un motivo de 255 caracteres si cabe, tambien en el motivo de la devolucion.
        $this->setStatus($redemption, 'CANCELADO', str_repeat('a', 255))->assertOk();
        $this->assertSame(255, mb_strlen($redemption->fresh()->motivo_cancelacion));
        $this->assertLessThanOrEqual(255, mb_strlen(PointMovement::query()->where('tipo', 'AJUSTE')->value('motivo')));
    }

    public function test_suspending_or_retiring_a_business_notifies_every_cancelled_redemption(): void
    {
        $jose = $this->makeClient('José Ruiz', 'jose@example.com', 500);
        $foreignReward = $this->makeReward($this->otherBusiness, 'Galleta', 50);

        $pending = $this->redeem($this->client, $this->reward);
        $confirmed = $this->redeem($this->client, $this->reward);
        app(RedemptionService::class)->updateStatus($this->admin, $confirmed->id, 'CONFIRMADO');
        $josePending = $this->redeem($jose, $this->reward);
        $foreign = $this->redeem($jose, $foreignReward);

        app(BusinessLifecycleService::class)->suspend($this->business);

        // Un aviso por cada canje cancelado, a su dueño.
        $cancelled = fn (User $user) => $user->notifications()->get()->filter(fn ($row) => $row->data['tipo'] === 'CANJE_CANCELADO')->values();
        $this->assertCount(2, $cancelled($this->client));
        $this->assertCount(1, $cancelled($jose));
        $this->assertEqualsCanonicalizing([$pending->id, $confirmed->id], $cancelled($this->client)->map(fn ($row) => $row->data['canje_id'])->all());

        $notice = $cancelled($jose)->first()->data;
        $this->assertSame('Canje cancelado', $notice['titulo']);
        $this->assertSame('Tu canje de «Café gratis» se canceló porque Sweet Art ya no está disponible. Te devolvimos 100 puntos.', $notice['mensaje']);
        $this->assertSame('El negocio se suspendió.', $notice['motivo']);
        $this->assertSame(100, $notice['puntos']);
        $this->assertSame($josePending->id, $notice['canje_id']);

        foreach ([$pending, $confirmed, $josePending] as $redemption) {
            $this->assertSame('El negocio se suspendió.', $redemption->fresh()->motivo_cancelacion);
        }

        // Dar de baja otro negocio avisa igual, y el canje guarda que fue por la baja.
        app(BusinessLifecycleService::class)->retire($this->otherBusiness, 'Cafe Aurora', null, $this->general);

        $this->assertSame('CANCELADO', $foreign->fresh()->estado);
        $this->assertSame('El negocio se dio de baja.', $foreign->fresh()->motivo_cancelacion);
        $this->assertCount(2, $cancelled($jose));
        $retired = $cancelled($jose)->firstWhere(fn ($row) => $row->data['canje_id'] === $foreign->id)->data;
        $this->assertSame('Tu canje de «Galleta» se canceló porque Cafe Aurora ya no está disponible. Te devolvimos 50 puntos.', $retired['mensaje']);
        $this->assertSame(500, $this->balance($jose));
    }

    public function test_status_change_stays_even_if_the_notification_fails(): void
    {
        $redemption = $this->redeem($this->client, $this->reward);

        // Cualquier envio de notificaciones falla a partir de aqui.
        $this->app->bind(Dispatcher::class, fn () => new class implements Dispatcher
        {
            public function send($notifiables, $notification): void
            {
                throw new RuntimeException('Sin servicio de notificaciones.');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null): void
            {
                throw new RuntimeException('Sin servicio de notificaciones.');
            }
        });

        Sanctum::actingAs($this->admin);
        $this->setStatus($redemption, 'CONFIRMADO')->assertOk()->assertJsonPath('data.estado', 'CONFIRMADO');
        $this->setStatus($redemption, 'CANCELADO')->assertOk()->assertJsonPath('data.estado', 'CANCELADO');

        $this->assertSame('CANCELADO', $redemption->fresh()->estado);
        $this->assertSame(1000, $this->balance($this->client));
        $this->assertSame(0, $this->client->notifications()->count());
    }

    public function test_client_lists_and_marks_only_own_notifications(): void
    {
        $jose = $this->makeClient('José Ruiz', 'jose@example.com', 500);
        $first = $this->redeem($this->client, $this->reward);
        $second = $this->redeem($this->client, $this->reward);
        $joseRedemption = $this->redeem($jose, $this->reward);

        $service = app(RedemptionService::class);
        $service->updateStatus($this->admin, $first->id, 'CONFIRMADO');
        $this->travel(1)->minutes();
        $service->updateStatus($this->admin, $second->id, 'CANCELADO', 'Se nos acabó');
        $service->updateStatus($this->admin, $joseRedemption->id, 'CONFIRMADO');

        Sanctum::actingAs($this->client);

        // Resumen para la campana: cuantas sin leer y la mas reciente.
        $this->getJson('/api/notifications/summary')
            ->assertOk()
            ->assertJsonPath('data.no_leidas', 2)
            ->assertJsonPath('data.ultima.tipo', 'CANJE_CANCELADO')
            ->assertJsonPath('data.ultima.negocio_nombre', 'Sweet Art')
            ->assertJsonPath('data.ultima.motivo', 'Se nos acabó')
            ->assertJsonPath('data.ultima.puntos', 100)
            ->assertJsonPath('data.ultima.leida', false);

        // Listado: solo las suyas, la mas nueva primero.
        $rows = $this->getJson('/api/notifications')->assertOk()->json('data');
        $this->assertSame(['CANJE_CANCELADO', 'CANJE_CONFIRMADO'], array_column($rows, 'tipo'));
        $this->assertSame([$second->id, $first->id], array_column($rows, 'canje_id'));
        $this->assertSame('Café gratis', $rows[0]['recompensa_nombre']);

        $this->patchJson('/api/notifications/'.$rows[0]['id'].'/read')->assertOk()->assertJsonPath('data.leida', true);
        $this->getJson('/api/notifications/summary')->assertOk()->assertJsonPath('data.no_leidas', 1)->assertJsonPath('data.ultima.tipo', 'CANJE_CONFIRMADO');

        // No puede marcar el aviso de otro cliente.
        $joseNoticeId = $jose->notifications()->first()->id;
        $this->patchJson('/api/notifications/'.$joseNoticeId.'/read')->assertNotFound();
        $this->assertNull($jose->notifications()->first()->read_at);

        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.no_leidas', 0);
        $this->getJson('/api/notifications/summary')->assertOk()->assertJsonPath('data.no_leidas', 0)->assertJsonPath('data.ultima', null);
        $this->assertSame(1, $jose->unreadNotifications()->count());
    }

    private function setStatus(Redemption $redemption, string $status, ?string $reason = null)
    {
        return $this->patchJson('/api/redemptions/'.$redemption->id.'/status', array_filter(['estado' => $status, 'motivo' => $reason], fn ($value) => $value !== null));
    }

    private function redeem(User $client, Reward $reward): Redemption
    {
        return app(RedemptionService::class)->create($client, $reward->id);
    }

    private function balance(User $client): int
    {
        return app(PointsService::class)->getUserBalance($client);
    }

    private function makeUser(Role $role, string $name, string $email, ?int $businessId = null): User
    {
        return $this->verified(User::query()->create([
            'nombre' => $name,
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]));
    }

    private function makeClient(string $name, string $email, int $points): User
    {
        $client = $this->makeUser($this->clienteRole, $name, $email);

        PointMovement::query()->create([
            'usuario_id' => $client->id,
            'negocio_id' => null,
            'cantidad' => $points,
            'tipo' => 'GANANCIA',
            'fecha' => now(),
        ]);

        return $client;
    }

    private function makeReward(Business $business, string $name, int $points): Reward
    {
        return Reward::query()->create([
            'negocio_id' => $business->id,
            'nombre' => $name,
            'puntos_requeridos' => $points,
            'cantidad_disponible' => 20,
            'estado' => true,
        ]);
    }
}
