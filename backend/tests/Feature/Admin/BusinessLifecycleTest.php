<?php

namespace Tests\Feature\Admin;

use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\BattlePassService;
use App\Services\BusinessLifecycleService;
use App\Services\PointsService;
use App\Services\QrService;
use App\Services\RedemptionService;
use App\Services\SaleService;
use Database\Seeders\BattlePassTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * Suspender, reactivar y dar de baja un negocio con todo lo que depende de el.
 */
class BusinessLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const SUSPENDED = 'Tu negocio está suspendido. Comunícate con el administrador general.';

    private const RETIRED = 'Este negocio está dado de baja.';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;
    private Business $otherBusiness;
    private User $general;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->business = Business::query()->create(['nombre' => 'Sweet Art', 'estado' => true, 'fecha_registro' => now()]);
        $this->otherBusiness = Business::query()->create(['nombre' => 'Cafe Aurora', 'estado' => true, 'fecha_registro' => now()]);
        $this->general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
    }

    public function test_suspending_cancels_undelivered_redemptions_and_refunds_the_points(): void
    {
        $this->seed(BattlePassTierSeeder::class);

        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $client = $this->makeClient('María López', 'maria@example.com', 1000, $this->business);
        $reward = $this->makeReward($this->business, 'Café gratis', 100, 5);
        $foreign = $this->makeReward($this->otherBusiness, 'Galleta', 50, 5);

        $pending = $this->redeem($client, $reward);
        $confirmed = $this->redeem($client, $reward, 'CONFIRMADO', $admin);
        $completed = $this->redeem($client, $reward, 'COMPLETADO', $admin);
        $cancelled = $this->redeem($client, $reward, 'CANCELADO', $admin);
        $foreignPending = $this->redeem($client, $foreign);

        // 1000 - 3 canjes de 100 sin devolver (el cancelado ya se devolvio) - 50 del otro negocio.
        $this->assertSame(650, $this->balance($client));
        $this->assertSame(2, $reward->fresh()->cantidad_disponible);
        $earnedBefore = $this->earned($client);
        $levelBefore = $this->level($client);
        $this->assertGreaterThan(1, $levelBefore);

        Sanctum::actingAs($this->general);
        $this->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => false])
            ->assertOk()
            ->assertJsonPath('message', 'Negocio suspendido correctamente.')
            ->assertJsonPath('data.estado', false)
            ->assertJsonPath('data.situacion', 'SUSPENDIDO')
            ->assertJsonPath('data.resumen.canjes_cancelados', 2)
            ->assertJsonPath('data.resumen.puntos_devueltos', 200)
            ->assertJsonPath('data.resumen.clientes_con_devolucion', 1)
            ->assertJsonPath('data.resumen.administradores_sin_acceso', 1);

        // Solo se cancelan los que el negocio no habia entregado; los de otro negocio no se tocan.
        $this->assertSame('CANCELADO', $pending->fresh()->estado);
        $this->assertSame('CANCELADO', $confirmed->fresh()->estado);
        $this->assertSame('COMPLETADO', $completed->fresh()->estado);
        $this->assertSame('CANCELADO', $cancelled->fresh()->estado);
        $this->assertSame('PENDIENTE', $foreignPending->fresh()->estado);

        // Los puntos vuelven al saldo y la existencia a la recompensa.
        $this->assertSame(850, $this->balance($client));
        $this->assertSame(4, $reward->fresh()->cantidad_disponible);
        $this->assertSame(5 - 1, $foreign->fresh()->cantidad_disponible);

        // La devolucion explica su motivo y no cuenta como puntos ganados: el nivel no cambia.
        $refunds = PointMovement::query()
            ->where('usuario_id', $client->id)
            ->where('motivo', 'Devolución: canje de «Café gratis» cancelado porque Sweet Art se suspendió')
            ->get();
        $this->assertCount(2, $refunds);
        $this->assertSame(['AJUSTE'], $refunds->pluck('tipo')->unique()->all());
        $this->assertSame([null], $refunds->pluck('otorgado_por')->unique()->all());
        $this->assertSame($earnedBefore, $this->earned($client));
        $this->assertSame($levelBefore, $this->level($client));
    }

    public function test_suspending_cancels_live_qr_codes_and_blocks_new_ones(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $client = $this->makeClient('María López', 'maria@example.com', 0);
        $product = $this->makeProduct($this->business, 'Cupcake', 10);

        Sanctum::actingAs($admin);
        $sale = $this->postJson('/api/sales', ['items' => [['producto_id' => $product->id, 'cantidad' => 2]]])->assertCreated()->json('data');
        // Un QR que ya vencio sin que nadie lo usara y uno vigente de otro negocio.
        $stale = $this->makeQr($this->business, 15, now()->subMinute());
        $foreign = $this->makeQr($this->otherBusiness, 30);

        Sanctum::actingAs($this->general);
        $this->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => false])
            ->assertOk()
            ->assertJsonPath('data.resumen.qr_cancelados', 1);

        $this->assertSame('CANCELADO', QrCode::query()->findOrFail($sale['qr']['id'])->estado);
        // El vencido se queda como estaba (cuenta como expirado) y el del otro negocio sigue vigente.
        $this->assertSame('ACTIVO', $stale->fresh()->estado);
        $this->assertSame('ACTIVO', $foreign->fresh()->estado);

        // Ni el QR cancelado ni uno que hubiera quedado vigente dan puntos.
        $leftover = $this->makeQr($this->business, 40);
        Sanctum::actingAs($client);
        foreach ([$sale['qr']['token'], $leftover->token] as $token) {
            $this->postJson('/api/qr/redeem', ['token' => $token])
                ->assertStatus(422)
                ->assertJsonPath('message', QrService::BUSINESS_UNAVAILABLE_MESSAGE);
        }
        $this->assertSame(0, $this->balance($client));
        // El del otro negocio se canjea normal.
        $this->postJson('/api/qr/redeem', ['token' => $foreign->token])->assertCreated();
        $this->assertSame(30, $this->balance($client));

        // No se le pueden generar QR ni registrar ventas.
        Sanctum::actingAs($this->general);
        $this->postJson('/api/qr/generate', ['negocio_id' => $this->business->id, 'puntos' => 20])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El negocio está suspendido: no puede generar códigos QR.');

        Sanctum::actingAs($admin->fresh());
        $this->postJson('/api/sales', ['items' => [['producto_id' => $product->id, 'cantidad' => 1]]])
            ->assertStatus(401)
            ->assertJsonPath('message', self::SUSPENDED);

        // El servicio tambien lo rechaza por si mismo, sin depender del middleware.
        try {
            app(SaleService::class)->create($admin->fresh(), [['producto_id' => $product->id, 'cantidad' => 1]]);
            $this->fail('Un negocio suspendido no debe registrar ventas.');
        } catch (RuntimeException $exception) {
            $this->assertSame('El negocio está suspendido: no puede generar códigos QR.', $exception->getMessage());
        }

        $this->assertSame(1, Sale::query()->where('negocio_id', $this->business->id)->count());
    }

    public function test_suspended_business_admins_lose_their_sessions_and_cannot_log_in(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $otherAdmin = $this->makeUser($this->adminNegocioRole, 'otro@example.com', $this->otherBusiness->id);
        $token = $admin->createToken('panel')->plainTextToken;
        $otherToken = $otherAdmin->createToken('panel')->plainTextToken;

        $this->withFreshToken($token)->getJson('/api/businesses')->assertOk();

        app(BusinessLifecycleService::class)->suspend($this->business);

        // Sus sesiones abiertas se cierran; las de otro negocio siguen.
        $this->assertSame(0, $admin->tokens()->count());
        $this->assertSame(1, $otherAdmin->tokens()->count());
        $this->withFreshToken($token)->getJson('/api/businesses')->assertStatus(401);
        $this->withFreshToken($otherToken)->getJson('/api/businesses')->assertOk();

        // Un token que hubiera sobrevivido tampoco sirve: lo detiene el middleware de roles...
        $survivor = $admin->createToken('viejo')->plainTextToken;
        $this->withFreshToken($survivor)->getJson('/api/products')
            ->assertStatus(401)
            ->assertJsonPath('message', self::SUSPENDED);
        // ...pero si puede cerrar sesion.
        $this->withFreshToken($survivor)->postJson('/api/auth/logout')->assertOk();
        $this->assertSame(0, $admin->tokens()->count());

        // No puede volver a entrar, y se le explica por que.
        $this->withoutToken();
        $this->resetAuth();
        $this->postJson('/api/auth/login', ['correo' => 'dueno@example.com', 'password' => 'Password123', 'app' => 'panel'])
            ->assertStatus(422)
            ->assertJsonPath('message', self::SUSPENDED)
            ->assertJsonPath('errors.correo.0', self::SUSPENDED);
        $this->assertSame(0, $admin->tokens()->count());

        // El administrador de otro negocio y el general entran normal.
        $this->resetAuth();
        $this->postJson('/api/auth/login', ['correo' => 'otro@example.com', 'password' => 'Password123', 'app' => 'panel'])->assertOk();
        $this->resetAuth();
        $this->postJson('/api/auth/login', ['correo' => 'general@example.com', 'password' => 'Password123', 'app' => 'panel'])->assertOk();
    }

    public function test_clients_do_not_see_or_redeem_rewards_of_a_suspended_business(): void
    {
        $client = $this->makeClient('María López', 'maria@example.com', 500);
        $reward = $this->makeReward($this->business, 'Café gratis', 100, 5);
        $foreign = $this->makeReward($this->otherBusiness, 'Galleta', 50, 5);

        Sanctum::actingAs($client);
        $this->assertEqualsCanonicalizing([$reward->id, $foreign->id], array_column($this->getJson('/api/rewards')->assertOk()->json('data'), 'id'));

        app(BusinessLifecycleService::class)->suspend($this->business);

        $this->assertSame([$foreign->id], array_column($this->getJson('/api/rewards')->assertOk()->json('data'), 'id'));
        $this->assertSame([], $this->getJson('/api/rewards?negocio_id='.$this->business->id)->assertOk()->json('data'));

        // Aunque tuviera la recompensa abierta en pantalla, ya no la puede canjear.
        $this->postJson('/api/redemptions', ['recompensa_id' => $reward->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Esta recompensa ya no está disponible.');
        $this->assertSame(500, $this->balance($client));
        $this->assertSame(5, $reward->fresh()->cantidad_disponible);
        $this->assertSame(0, Redemption::query()->count());

        // Las del otro negocio siguen funcionando.
        $this->postJson('/api/redemptions', ['recompensa_id' => $foreign->id])->assertCreated();

        // El administrador general las sigue viendo y puede editarlas mientras esta suspendido.
        Sanctum::actingAs($this->general);
        $this->assertContains($reward->id, array_column($this->getJson('/api/rewards')->assertOk()->json('data'), 'id'));
        $this->putJson('/api/rewards/'.$reward->id, ['cantidad_disponible' => 8])->assertOk()->assertJsonPath('data.cantidad_disponible', 8);
        $this->putJson('/api/businesses/'.$this->business->id, ['telefono' => '8341111111'])->assertOk();
    }

    public function test_reactivating_restores_access_and_rewards_but_not_the_cancelled_redemptions(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $client = $this->makeClient('María López', 'maria@example.com', 500);
        $reward = $this->makeReward($this->business, 'Café gratis', 100, 5);
        $redemption = $this->redeem($client, $reward);

        Sanctum::actingAs($this->general);
        $this->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => false])->assertOk();
        // Suspender dos veces no vuelve a hacer nada.
        $this->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => false])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Este negocio ya está suspendido.');

        $this->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Negocio reactivado correctamente.')
            ->assertJsonPath('data.estado', true)
            ->assertJsonPath('data.situacion', 'ACTIVO')
            ->assertJsonPath('data.resumen', null);
        $this->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => true])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Este negocio ya está activo.');

        // El canje cancelado se queda cancelado: el cliente ya recupero sus puntos.
        $this->assertSame('CANCELADO', $redemption->fresh()->estado);
        $this->assertSame(500, $this->balance($client));

        // El cliente vuelve a ver la recompensa y puede canjearla otra vez.
        Sanctum::actingAs($client);
        $this->assertSame([$reward->id], array_column($this->getJson('/api/rewards')->assertOk()->json('data'), 'id'));
        $this->postJson('/api/redemptions', ['recompensa_id' => $reward->id])->assertCreated();

        // Su administrador vuelve a entrar y a operar.
        $this->resetAuth();
        $this->postJson('/api/auth/login', ['correo' => 'dueno@example.com', 'password' => 'Password123', 'app' => 'panel'])->assertOk();
        $this->resetAuth();
        Sanctum::actingAs($admin->fresh());
        $this->getJson('/api/products')->assertOk();
    }

    public function test_status_is_no_longer_changed_through_the_update_endpoint(): void
    {
        Sanctum::actingAs($this->general);

        $this->putJson('/api/businesses/'.$this->business->id, ['estado' => false, 'telefono' => '8341111111'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El estado del negocio se cambia con Suspender o Reactivar.');

        $this->assertTrue($this->business->fresh()->estado);
        $this->assertNull($this->business->fresh()->telefono);
    }

    public function test_retiring_requires_the_business_name_as_confirmation(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $client = $this->makeClient('María López', 'maria@example.com', 500, $this->business);
        $redemption = $this->redeem($client, $this->makeReward($this->business, 'Café gratis', 100, 5));

        Sanctum::actingAs($this->general);
        $url = '/api/businesses/'.$this->business->id.'/baja';

        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('confirmacion');
        foreach (['Sweet', 'Cafe Aurora', 'Sweet Art 2'] as $wrong) {
            $this->postJson($url, ['confirmacion' => $wrong])
                ->assertStatus(422)
                ->assertJsonPath('errors.confirmacion.0', 'Escribe el nombre del negocio exactamente para confirmar.');
        }
        $this->postJson($url, ['confirmacion' => 'Sweet Art', 'motivo' => str_repeat('a', 256)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('motivo');

        // Nada cambio.
        $this->assertSame('ACTIVO', $this->business->fresh()->situation());
        $this->assertNotNull($admin->fresh());
        $this->assertSame('PENDIENTE', $redemption->fresh()->estado);
        $this->assertSame(400, $this->balance($client));
    }

    public function test_retiring_deletes_the_administrators_and_keeps_the_history(): void
    {
        $this->seed(BattlePassTierSeeder::class);

        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $inactiveAdmin = $this->makeUser($this->adminNegocioRole, 'socio@example.com', $this->business->id, false);
        $otherAdmin = $this->makeUser($this->adminNegocioRole, 'otro@example.com', $this->otherBusiness->id);
        $client = $this->makeClient('María López', 'maria@example.com', 300);
        $product = $this->makeProduct($this->business, 'Cupcake', 10);
        $foreignProduct = $this->makeProduct($this->otherBusiness, 'Latte', 10);
        $reward = $this->makeReward($this->business, 'Café gratis', 100, 5);
        $foreignReward = $this->makeReward($this->otherBusiness, 'Galleta', 50, 5);

        // El cliente gana puntos con una venta del administrador que se va a borrar.
        Sanctum::actingAs($admin);
        $sale = $this->postJson('/api/sales', ['items' => [['producto_id' => $product->id, 'cantidad' => 3]]])->assertCreated()->json('data');
        Sanctum::actingAs($client);
        $this->postJson('/api/qr/redeem', ['token' => $sale['qr']['token']])->assertCreated();
        $this->assertSame($admin->id, (int) PointMovement::query()->where('venta_id', $sale['id'])->value('otorgado_por'));

        // Un canje pendiente (que avisa al administrador), una sesion abierta, un enlace de recuperacion y su foto.
        $redemption = $this->redeem($client, $reward);
        $this->assertSame(1, $admin->notifications()->count());
        $admin->createToken('panel');
        $otherAdmin->createToken('panel');
        DB::table('password_reset_tokens')->insert(['email' => 'dueno@example.com', 'token' => 'x', 'created_at' => now()]);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()]);
        Storage::disk('public')->put('usuarios/fotoadmin.png', 'x');
        $admin->forceFill(['foto' => 'usuarios/fotoadmin.png'])->save();

        $this->assertSame(230, $this->balance($client));
        $earnedBefore = $this->earned($client);
        $levelBefore = $this->level($client);
        $this->assertSame(330, $earnedBefore);
        $this->assertGreaterThan(1, $levelBefore);

        Sanctum::actingAs($this->general);
        // La confirmacion no distingue mayusculas ni espacios en los extremos.
        $this->postJson('/api/businesses/'.$this->business->id.'/baja', ['confirmacion' => '  sweet ART ', 'motivo' => 'Cerró el local'])
            ->assertOk()
            ->assertJsonPath('message', 'Negocio dado de baja correctamente.')
            ->assertJsonPath('data.negocio.situacion', 'BAJA')
            ->assertJsonPath('data.negocio.estado', false)
            ->assertJsonPath('data.negocio.motivo_baja', 'Cerró el local')
            ->assertJsonPath('data.resumen.eliminado_por_completo', false)
            ->assertJsonPath('data.resumen.canjes_cancelados', 1)
            ->assertJsonPath('data.resumen.puntos_devueltos', 100)
            ->assertJsonPath('data.resumen.recompensas_desactivadas', 1)
            ->assertJsonPath('data.resumen.productos_desactivados', 1)
            ->assertJsonPath('data.resumen.administradores_borrados', 2);

        $this->assertNotNull($this->business->fresh()->fecha_baja);

        // Las cuentas de sus administradores (activas o no) ya no existen, ni nada de lo que colgaba de ellas.
        $this->assertNull(User::query()->find($admin->id));
        $this->assertNull(User::query()->find($inactiveAdmin->id));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $admin->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $admin->id)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'dueno@example.com')->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $admin->id)->count());
        Storage::disk('public')->assertMissing('usuarios/fotoadmin.png');
        // Las de otro negocio no se tocan.
        $this->assertNotNull($otherAdmin->fresh());
        $this->assertSame(1, $otherAdmin->tokens()->count());

        // Recompensas y productos del negocio quedan inactivos; los de otro negocio siguen activos.
        $this->assertFalse($reward->fresh()->estado);
        $this->assertFalse(Product::query()->findOrFail($product->id)->estado);
        $this->assertNotNull(Product::query()->findOrFail($product->id)->desactivado_en);
        $this->assertTrue($foreignReward->fresh()->estado);
        $this->assertTrue($foreignProduct->fresh()->estado);

        // El historial se conserva, ya sin autor.
        $this->assertDatabaseHas('ventas', ['id' => $sale['id'], 'negocio_id' => $this->business->id, 'creado_por' => null]);
        $this->assertDatabaseHas('movimientos_puntos', ['venta_id' => $sale['id'], 'tipo' => 'GANANCIA', 'cantidad' => 30, 'otorgado_por' => null]);
        $this->assertDatabaseHas('codigos_qr', ['id' => $sale['qr']['id'], 'estado' => 'UTILIZADO']);
        $this->assertSame('CANCELADO', $redemption->fresh()->estado);
        $this->assertDatabaseHas('movimientos_puntos', [
            'usuario_id' => $client->id,
            'tipo' => 'AJUSTE',
            'motivo' => 'Devolución: canje de «Café gratis» cancelado porque Sweet Art se dio de baja',
        ]);

        // El cliente conserva lo que gano: solo recupero los puntos del canje cancelado.
        $this->assertSame(330, $this->balance($client));
        $this->assertSame($earnedBefore, $this->earned($client));
        $this->assertSame($levelBefore, $this->level($client));

        // El negocio queda de solo lectura y no se puede reactivar ni dar de baja otra vez.
        $id = $this->business->id;
        $this->putJson("/api/businesses/{$id}", ['telefono' => '8341111111'])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->putJson("/api/businesses/{$id}/links", ['enlaces' => []])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->deleteJson("/api/businesses/{$id}/logo")->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->patchJson("/api/businesses/{$id}/status", ['estado' => true])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Este negocio está dado de baja. No se puede reactivar.');
        $this->patchJson("/api/businesses/{$id}/status", ['estado' => false])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->postJson("/api/businesses/{$id}/baja", ['confirmacion' => 'Sweet Art'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Este negocio ya está dado de baja.');

        // Tampoco se le crean recompensas, administradores ni QR, ni se editan sus recompensas y productos.
        $this->postJson('/api/rewards', ['negocio_id' => $id, 'nombre' => 'Nueva', 'puntos_requeridos' => 10, 'cantidad_disponible' => 1])
            ->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->putJson('/api/rewards/'.$reward->id, ['nombre' => 'Otro nombre'])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->patchJson('/api/rewards/'.$reward->id.'/status', ['estado' => true])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->putJson('/api/rewards/'.$foreignReward->id, ['negocio_id' => $id])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->putJson('/api/products/'.$product->id, ['nombre' => 'Otro nombre'])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->patchJson('/api/products/'.$product->id.'/status', ['estado' => true])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->postJson('/api/qr/generate', ['negocio_id' => $id, 'puntos' => 20])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->postJson('/api/admin/administrators', [
            'nombre' => 'Nuevo', 'correo' => 'nuevo@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'rol' => 'ADMINISTRADOR_NEGOCIO', 'negocio_id' => $id,
        ])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->putJson('/api/admin/administrators/'.$otherAdmin->id, ['negocio_id' => $id])->assertStatus(422)->assertJsonPath('message', self::RETIRED);
        $this->assertFalse($reward->fresh()->estado);
        $this->assertSame($this->otherBusiness->id, $otherAdmin->fresh()->negocio_id);

        // El administrador general lo sigue viendo en su lista, marcado como baja...
        $listed = collect($this->getJson('/api/businesses')->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertSame('BAJA', $listed['situacion']);
        // ...y su nombre queda libre para un negocio nuevo.
        $this->postJson('/api/businesses', ['nombre' => 'Sweet Art'])->assertCreated()->assertJsonPath('data.situacion', 'ACTIVO');

        // Para el cliente ya no existe: ni en el directorio ni en las recompensas.
        Sanctum::actingAs($client);
        $this->assertNotContains($id, array_column($this->getJson('/api/directory/businesses')->assertOk()->json('data'), 'id'));
        $this->assertSame([$foreignReward->id], array_column($this->getJson('/api/rewards')->assertOk()->json('data'), 'id'));
        // Y conserva su historial de canjes y de puntos.
        $this->assertSame(['Café gratis'], array_column($this->getJson('/api/redemptions/my')->assertOk()->json('data'), 'recompensa_nombre'));
    }

    public function test_retiring_a_suspended_business_works_too(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $client = $this->makeClient('María López', 'maria@example.com', 300, $this->business);
        $redemption = $this->redeem($client, $this->makeReward($this->business, 'Café gratis', 100, 5));

        Sanctum::actingAs($this->general);
        $this->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => false])->assertOk();
        $this->assertSame(300, $this->balance($client));

        $this->postJson('/api/businesses/'.$this->business->id.'/baja', ['confirmacion' => 'Sweet Art'])
            ->assertOk()
            ->assertJsonPath('data.negocio.situacion', 'BAJA')
            ->assertJsonPath('data.negocio.motivo_baja', null)
            // Los canjes ya se habian cancelado al suspender: no se devuelve nada dos veces.
            ->assertJsonPath('data.resumen.canjes_cancelados', 0)
            ->assertJsonPath('data.resumen.administradores_borrados', 1);

        $this->assertNull(User::query()->find($admin->id));
        $this->assertSame('CANCELADO', $redemption->fresh()->estado);
        $this->assertSame(300, $this->balance($client));
    }

    public function test_retiring_keeps_earned_points_from_adjustments_made_by_a_deleted_account(): void
    {
        // Una cuenta que fue administrador general, ajusto puntos y despues paso a ser administrador del negocio.
        $former = $this->makeUser($this->adminGeneralRole, 'antes@example.com');
        $client = $this->makeClient('María López', 'maria@example.com', 0);
        app(PointsService::class)->adjustPoints($former, 'maria@example.com', 120, 'Compensación', $this->business->id);
        $former->update(['rol_id' => $this->adminNegocioRole->id, 'negocio_id' => $this->business->id]);
        $this->assertSame(120, $this->earned($client));

        Sanctum::actingAs($this->general);
        $this->postJson('/api/businesses/'.$this->business->id.'/baja', ['confirmacion' => 'Sweet Art'])->assertOk();

        // El ajuste sigue contando como puntos ganados: paso a nombre de quien ejecuto la baja.
        $this->assertNull(User::query()->find($former->id));
        $this->assertDatabaseHas('movimientos_puntos', ['usuario_id' => $client->id, 'tipo' => 'AJUSTE', 'cantidad' => 120, 'otorgado_por' => $this->general->id]);
        $this->assertSame(120, $this->earned($client));
        $this->assertSame(120, $this->balance($client));
    }

    public function test_retiring_a_business_without_history_deletes_it_completely(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $reward = $this->makeReward($this->business, 'Café gratis', 100, 5);
        $product = $this->makeProduct($this->business, 'Cupcake', 10);
        $foreignReward = $this->makeReward($this->otherBusiness, 'Galleta', 50, 5);

        foreach (['negocios/logo1.png', 'negocios/portada1.png', 'recompensas/foto1.png', 'usuarios/admin1.png', 'recompensas/ajena1.png'] as $path) {
            Storage::disk('public')->put($path, 'x');
        }
        $this->business->update(['logo' => 'negocios/logo1.png', 'portada' => 'negocios/portada1.png']);
        $reward->forceFill(['foto' => 'recompensas/foto1.png'])->save();
        $foreignReward->forceFill(['foto' => 'recompensas/ajena1.png'])->save();
        $admin->forceFill(['foto' => 'usuarios/admin1.png'])->save();

        Sanctum::actingAs($this->general);
        $this->getJson('/api/businesses/'.$this->business->id.'/impacto')->assertOk()->assertJsonPath('data.tiene_historial', false);

        $this->postJson('/api/businesses/'.$this->business->id.'/baja', ['confirmacion' => 'Sweet Art'])
            ->assertOk()
            ->assertJsonPath('message', 'El negocio no tenía historial y se eliminó por completo.')
            ->assertJsonPath('data.negocio', null)
            ->assertJsonPath('data.resumen.eliminado_por_completo', true)
            ->assertJsonPath('data.resumen.administradores_borrados', 1);

        $this->assertNull(Business::query()->find($this->business->id));
        $this->assertNull(User::query()->find($admin->id));
        $this->assertNull(Reward::query()->find($reward->id));
        $this->assertNull(Product::query()->find($product->id));
        foreach (['negocios/logo1.png', 'negocios/portada1.png', 'recompensas/foto1.png', 'usuarios/admin1.png'] as $path) {
            Storage::disk('public')->assertMissing($path);
        }

        // Lo de otro negocio sigue ahi.
        $this->assertNotNull($foreignReward->fresh());
        Storage::disk('public')->assertExists('recompensas/ajena1.png');
        $this->assertNotNull($this->otherBusiness->fresh());
    }

    public function test_impact_reports_what_suspending_or_retiring_would_change(): void
    {
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $this->makeUser($this->adminNegocioRole, 'socio@example.com', $this->business->id, false);
        $this->makeUser($this->adminNegocioRole, 'otro@example.com', $this->otherBusiness->id);
        $maria = $this->makeClient('María López', 'maria@example.com', 1000);
        $jose = $this->makeClient('José Ruiz', 'jose@example.com', 1000);

        $reward = $this->makeReward($this->business, 'Café gratis', 100, 9);
        $this->makeReward($this->business, 'Pausada', 100, 9, false);
        $foreign = $this->makeReward($this->otherBusiness, 'Galleta', 50, 9);
        $this->makeProduct($this->business, 'Cupcake', 10);
        $this->makeProduct($this->business, 'Pastel', 25);
        $this->makeProduct($this->business, 'Viejo', 5, false);
        $this->makeProduct($this->otherBusiness, 'Latte', 10);

        $this->redeem($maria, $reward);
        $this->redeem($maria, $reward, 'CONFIRMADO', $admin);
        $this->redeem($jose, $reward);
        $this->redeem($jose, $reward, 'COMPLETADO', $admin);
        $this->redeem($jose, $foreign);

        $this->makeQr($this->business, 10);
        $this->makeQr($this->business, 10, now()->subMinute());
        $this->makeQr($this->otherBusiness, 10);

        Sanctum::actingAs($this->general);
        $impact = $this->getJson('/api/businesses/'.$this->business->id.'/impacto')->assertOk()->json('data');

        $this->assertSame($this->business->id, $impact['negocio_id']);
        $this->assertSame('Sweet Art', $impact['nombre']);
        $this->assertSame('ACTIVO', $impact['situacion']);
        $this->assertSame(1, $impact['recompensas_activas']);
        $this->assertSame(2, $impact['productos_activos']);
        $this->assertSame(3, $impact['canjes_por_cancelar']);
        $this->assertSame(300, $impact['puntos_a_devolver']);
        $this->assertSame(2, $impact['clientes_afectados']);
        $this->assertSame(1, $impact['qr_vigentes']);
        $this->assertTrue($impact['tiene_historial']);
        // Sus administradores, activos o no, y solo los suyos.
        $this->assertSame(['dueno@example.com', 'socio@example.com'], array_column($impact['administradores'], 'correo'));
        $this->assertSame(['id', 'nombre', 'correo'], array_keys($impact['administradores'][0]));

        // Consultar el impacto no cambia nada.
        $this->assertTrue($this->business->fresh()->estado);
        $this->assertSame(3, Redemption::query()->whereIn('estado', RedemptionService::UNDELIVERED)->whereIn('recompensa_id', [$reward->id])->count());
    }

    public function test_only_the_general_admin_can_suspend_reactivate_or_retire(): void
    {
        $businessAdmin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $client = $this->makeClient('María López', 'maria@example.com', 0);
        $id = $this->otherBusiness->id;

        foreach ([$businessAdmin, $client] as $actor) {
            Sanctum::actingAs($actor);
            $this->getJson("/api/businesses/{$id}/impacto")->assertForbidden();
            $this->patchJson("/api/businesses/{$id}/status", ['estado' => false])->assertForbidden();
            $this->postJson("/api/businesses/{$id}/baja", ['confirmacion' => 'Cafe Aurora'])->assertForbidden();
        }

        // Tampoco sobre su propio negocio.
        Sanctum::actingAs($businessAdmin);
        $own = $this->business->id;
        $this->getJson("/api/businesses/{$own}/impacto")->assertForbidden();
        $this->postJson("/api/businesses/{$own}/baja", ['confirmacion' => 'Sweet Art'])->assertForbidden();

        $this->assertSame('ACTIVO', $this->otherBusiness->fresh()->situation());
        $this->assertSame('ACTIVO', $this->business->fresh()->situation());
        $this->resetAuth();
        $this->getJson("/api/businesses/{$id}/impacto")->assertUnauthorized();
    }

    private function makeUser(Role $role, string $email, ?int $businessId = null, bool $active = true): User
    {
        return $this->verified(User::query()->create([
            'nombre' => 'Usuario '.$email,
            'correo' => $email,
            'password' => 'Password123',
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => $active,
            'fecha_registro' => now(),
        ]));
    }

    /**
     * Cliente con puntos ganados. Si se indica el negocio, los puntos quedan como ganados ahi.
     */
    private function makeClient(string $name, string $email, int $points, ?Business $business = null): User
    {
        $client = $this->makeUser($this->clienteRole, $email);
        $client->update(['nombre' => $name]);

        if ($points > 0) {
            PointMovement::query()->create([
                'usuario_id' => $client->id,
                'negocio_id' => $business?->id,
                'cantidad' => $points,
                'tipo' => 'GANANCIA',
                'fecha' => now(),
            ]);
        }

        return $client;
    }

    private function makeReward(Business $business, string $name, int $points, int $stock, bool $active = true): Reward
    {
        return Reward::query()->create([
            'negocio_id' => $business->id,
            'nombre' => $name,
            'puntos_requeridos' => $points,
            'cantidad_disponible' => $stock,
            'estado' => $active,
        ]);
    }

    private function makeProduct(Business $business, string $name, int $points, bool $active = true): Product
    {
        return Product::query()->create([
            'negocio_id' => $business->id,
            'nombre' => $name,
            'puntos' => $points,
            'estado' => $active,
        ]);
    }

    private function makeQr(Business $business, int $points, mixed $expiresAt = null): QrCode
    {
        return QrCode::query()->create([
            'negocio_id' => $business->id,
            'token' => strtoupper(bin2hex(random_bytes(24))),
            'puntos' => $points,
            'estado' => 'ACTIVO',
            'fecha_creacion' => now(),
            'fecha_expiracion' => $expiresAt ?? now()->addMinutes(5),
        ]);
    }

    /**
     * El cliente canjea la recompensa; si se indica, el negocio deja el canje en ese estado.
     */
    private function redeem(User $client, Reward $reward, ?string $status = null, ?User $admin = null): Redemption
    {
        $service = app(RedemptionService::class);
        $redemption = $service->create($client, $reward->id);

        // Para entregar hay que confirmar antes.
        if ($status === 'COMPLETADO') {
            $service->updateStatus($admin, $redemption->id, 'CONFIRMADO');
        }

        if ($status !== null) {
            $redemption = $service->updateStatus($admin, $redemption->id, $status);
        }

        return $redemption;
    }

    private function balance(User $client): int
    {
        return app(PointsService::class)->getUserBalance($client);
    }

    private function earned(User $client): int
    {
        return app(PointsService::class)->getUserEarnedPoints($client);
    }

    private function level(User $client): int
    {
        return app(BattlePassService::class)->currentLevel($client);
    }

    /**
     * Deja la peticion siguiente sin usuario en memoria: se identifica solo con lo que mande (token o nada).
     */
    private function resetAuth(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
        // Sanctum::actingAs deja "sanctum" como guard por defecto; el inicio de sesion usa el de siempre.
        $this->app['auth']->shouldUse('web');
    }

    private function withFreshToken(string $token): static
    {
        $this->resetAuth();

        return $this->withToken($token);
    }
}
