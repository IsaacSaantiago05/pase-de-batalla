<?php

namespace Tests\Feature\Clients;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Models\BattlePassTier;
use App\Models\Business;
use App\Models\IslandConfiguration;
use App\Models\IslandElement;
use App\Models\PointMovement;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBattlePassTier;
use App\Models\UserIslandElement;
use App\Services\RedemptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Un cliente elimina su cuenta desde la app: es inmediato, pide la contraseña y una confirmacion, borra sus
 * datos personales y conserva, ya sin relacion con la persona, el historial que es de los negocios.
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123!';

    // PNG real de 1x1 pixel (al guardarlo se recodifica con GD).
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;
    private User $owner;
    private User $general;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->business = Business::query()->create(['nombre' => 'Café Central', 'estado' => true, 'fecha_registro' => now()]);
        $this->owner = $this->makeUser($this->adminNegocioRole, 'Dueña', 'negocio@example.com', $this->business->id);
        $this->general = $this->makeUser($this->adminGeneralRole, 'General', 'general@example.com');
    }

    public function test_it_asks_for_the_password_and_an_explicit_confirmation(): void
    {
        $client = $this->makeClient('María López', 'maria@example.com', 200);
        $token = $this->tokenFor($client);

        // Sin contraseña, con una incorrecta o sin confirmar: no pasa nada.
        $this->as($token)->postJson('/api/profile/delete', ['confirmacion' => true])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_actual.0', 'Escribe tu contraseña para eliminar tu cuenta.');

        $this->as($token)->postJson('/api/profile/delete', ['password_actual' => 'OtraCosa123!', 'confirmacion' => true])
            ->assertStatus(422)
            ->assertJsonPath('errors.password_actual.0', 'La contraseña no es correcta.');

        $this->as($token)->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD])
            ->assertStatus(422)
            ->assertJsonPath('errors.confirmacion.0', 'Confirma que quieres eliminar tu cuenta de forma definitiva.');

        $this->as($token)->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => false])
            ->assertStatus(422);

        $client->refresh();
        $this->assertFalse($client->isDeleted());
        $this->assertSame('maria@example.com', $client->correo);
        $this->as($token)->getJson('/api/auth/me')->assertOk();
    }

    public function test_deleting_the_account_removes_personal_data_and_closes_every_session(): void
    {
        $this->seedLevelsAndIsland();
        $client = $this->makeClient('María López', 'maria@example.com', 200);

        // Todo lo que una cuenta puede tener: foto, dos sesiones, avisos, isla, un nivel reclamado, terminos
        // aceptados, un enlace de recuperacion pendiente y un codigo de verificacion en camino.
        $token = $this->tokenFor($client);
        $otherPhone = $this->tokenFor($client);
        $this->as($token)->post('/api/profile/photo', ['imagen' => $this->image()], ['Accept' => 'application/json'])->assertOk();
        $photo = $client->fresh()->foto;
        Storage::disk('public')->assertExists($photo);

        $element = IslandElement::query()->firstOrFail();
        UserIslandElement::query()->create(['usuario_id' => $client->id, 'elemento_id' => $element->id, 'fecha_desbloqueo' => now()]);
        IslandConfiguration::query()->create(['usuario_id' => $client->id, 'elemento_id' => $element->id, 'posicion_x' => 1, 'posicion_y' => 1, 'estado' => true]);
        $tier = BattlePassTier::query()->orderBy('nivel')->firstOrFail();
        UserBattlePassTier::query()->create(['usuario_id' => $client->id, 'tier_id' => $tier->id, 'puntos_bono' => $tier->puntos_bono, 'fecha_reclamo' => now()]);
        $client->legalAcceptances()->create(['version' => '2026-12-02', 'aceptado_en' => now()]);
        DB::table('password_reset_tokens')->insert(['email' => 'maria@example.com', 'token' => Hash::make('enlace'), 'created_at' => now()]);
        DB::table('notifications')->insert([
            'id' => '11111111-1111-4111-8111-111111111111',
            'type' => 'aviso',
            'notifiable_type' => $client->getMorphClass(),
            'notifiable_id' => $client->id,
            'data' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $client->forceFill(['correo_verificado_en' => null])->save();
        $this->as($token)->postJson('/api/auth/email/code')->assertOk();

        $movements = PointMovement::query()->where('usuario_id', $client->id)->count();

        $this->as($token)->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', ProfileController::ACCOUNT_DELETED_MESSAGE);

        // La fila queda, sin nada que identifique a la persona.
        $client->refresh();
        $this->assertTrue($client->isDeleted());
        $this->assertSame(User::DELETED_NAME, $client->nombre);
        $this->assertMatchesRegularExpression('/^eliminada-'.$client->id.'-[a-z0-9]{20}@cuenta-eliminada\.invalid$/', $client->correo);
        $this->assertFalse($client->isActive());
        $this->assertFalse($client->hasVerifiedEmail());
        $this->assertNull($client->foto);
        $this->assertNull($client->remember_token);
        $this->assertFalse(Hash::check(self::PASSWORD, $client->password));
        $this->assertDatabaseMissing('usuarios', ['correo' => 'maria@example.com']);
        $this->assertDatabaseMissing('usuarios', ['nombre' => 'María López']);
        Storage::disk('public')->assertMissing($photo);

        // Lo que era solo suyo se borra.
        $this->assertSame(0, $client->tokens()->count());
        $this->assertSame(0, $client->notifications()->count());
        $this->assertSame(0, $client->legalAcceptances()->count());
        $this->assertSame(0, UserIslandElement::query()->where('usuario_id', $client->id)->count());
        $this->assertSame(0, IslandConfiguration::query()->where('usuario_id', $client->id)->count());
        $this->assertSame(0, UserBattlePassTier::query()->where('usuario_id', $client->id)->count());
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'maria@example.com']);
        $this->assertDatabaseMissing('codigos_verificacion_correo', ['usuario_id' => $client->id]);

        // Sus movimientos de puntos siguen ahi: son historial del negocio.
        $this->assertSame($movements, PointMovement::query()->where('usuario_id', $client->id)->count());

        // Ninguna sesion sigue abierta, ni en este telefono ni en el otro.
        $this->as($token)->getJson('/api/auth/me')->assertStatus(401);
        $this->as($otherPhone)->getJson('/api/points/balance')->assertStatus(401);
    }

    public function test_nobody_can_get_back_into_a_deleted_account(): void
    {
        Notification::fake();
        $client = $this->makeClient('María López', 'maria@example.com', 200);
        $this->deleteAccount($client);
        $placeholder = $client->fresh()->correo;

        // Ni con el correo de antes ni con el de relleno.
        foreach (['maria@example.com', $placeholder] as $email) {
            $this->postJson('/api/auth/login', ['correo' => $email, 'password' => self::PASSWORD, 'app' => 'cliente'])
                ->assertStatus(422)
                ->assertJsonPath('message', 'Credenciales inválidas.');
        }

        // "Olvidé mi contraseña" responde como con cualquier correo sin cuenta y no manda nada.
        $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'maria@example.com']))
            ->assertOk()
            ->assertJsonPath('message', AuthController::RESET_LINK_MESSAGE);
        Notification::assertNothingSent();

        // El administrador general tampoco puede revivirla, editarla ni darle puntos.
        $this->as($this->tokenFor($this->general, 'panel'));
        $this->getJson("/api/users/{$client->id}")->assertStatus(404)->assertJsonPath('message', User::DELETED_MESSAGE);
        $this->patchJson("/api/users/{$client->id}/status", ['estado' => true])->assertStatus(404);
        $this->putJson("/api/users/{$client->id}", ['correo' => 'maria@example.com', 'nombre' => 'María López'])->assertStatus(404);
        $this->postJson('/api/points/adjustments', ['correo' => $placeholder, 'cantidad' => 50, 'motivo' => 'Ajuste de prueba'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('correo');

        $client->refresh();
        $this->assertFalse($client->isActive());
        $this->assertSame(User::DELETED_NAME, $client->nombre);

        // Y ya no aparece entre los usuarios.
        $listed = collect($this->getJson('/api/users')->assertOk()->json('data'))->pluck('id');
        $this->assertNotContains($client->id, $listed);
    }

    public function test_undelivered_redemptions_are_cancelled_and_delivered_ones_stay(): void
    {
        $client = $this->makeClient('María López', 'maria@example.com', 1000);
        $coffee = $this->makeReward('Café', 100, 5);
        $cake = $this->makeReward('Pastel', 200, 5);
        $token = $this->tokenFor($client);

        // Tres canjes: uno pendiente, uno confirmado y uno ya entregado.
        $pending = $this->redeem($token, $coffee);
        $confirmed = $this->redeem($token, $coffee);
        $delivered = $this->redeem($token, $cake);

        $ownerToken = $this->tokenFor($this->owner, 'panel');
        $this->as($ownerToken)->patchJson("/api/redemptions/{$confirmed}/status", ['estado' => 'CONFIRMADO'])->assertOk();
        $this->as($ownerToken)->patchJson("/api/redemptions/{$delivered}/status", ['estado' => 'CONFIRMADO'])->assertOk();
        $this->as($ownerToken)->patchJson("/api/redemptions/{$delivered}/status", ['estado' => 'COMPLETADO'])->assertOk();

        $this->assertSame(3, $coffee->fresh()->cantidad_disponible);
        $this->assertSame(4, $cake->fresh()->cantidad_disponible);
        $this->assertSame(3, $this->owner->notifications()->count());

        $this->as($token)->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])->assertOk();

        // Los dos sin entregar se cancelan y la existencia vuelve al negocio; el entregado no se toca.
        foreach ([$pending, $confirmed] as $id) {
            $this->assertDatabaseHas('canjes', ['id' => $id, 'estado' => 'CANCELADO', 'motivo_cancelacion' => RedemptionService::ACCOUNT_DELETED_REASON, 'usuario_id' => $client->id]);
        }
        $this->assertDatabaseHas('canjes', ['id' => $delivered, 'estado' => 'COMPLETADO', 'motivo_cancelacion' => null, 'usuario_id' => $client->id]);
        $this->assertSame(5, $coffee->fresh()->cantidad_disponible);
        $this->assertSame(4, $cake->fresh()->cantidad_disponible);

        // Cada cancelacion deja su devolucion en el historial, como cualquier otra.
        $refunds = PointMovement::query()->where('usuario_id', $client->id)->where('tipo', 'AJUSTE')->get();
        $this->assertCount(2, $refunds);
        $this->assertSame(200, (int) $refunds->sum('cantidad'));
        $this->assertSame('Devolución: canje de «Café» cancelado porque el cliente eliminó su cuenta', $refunds->first()->motivo);
        $this->assertNull($refunds->first()->otorgado_por);

        // El negocio conserva sus avisos de canje, ya sin el nombre de la persona.
        $notices = $this->owner->notifications()->get();
        $this->assertCount(3, $notices);
        foreach ($notices as $notice) {
            $this->assertSame(User::DELETED_NAME, $notice->data['cliente_nombre']);
            $this->assertStringStartsWith(User::DELETED_NAME.' canjeó "', $notice->data['mensaje']);
            $this->assertStringNotContainsString('María', json_encode($notice->data, JSON_UNESCAPED_UNICODE));
        }
        $this->assertSame(0, DB::table('notifications')->where('data', 'like', '%Mar%a L%pez%')->count());
    }

    public function test_the_business_history_and_statistics_do_not_change(): void
    {
        $maria = $this->makeClient('María López', 'maria@example.com', 300);
        $this->makeClient('Otro Cliente', 'otro@example.com', 120);
        $reward = $this->makeReward('Café', 100, 5);
        $delivered = $this->redeem($this->tokenFor($maria), $reward);

        $ownerToken = $this->tokenFor($this->owner, 'panel');
        $this->as($ownerToken)->patchJson("/api/redemptions/{$delivered}/status", ['estado' => 'CONFIRMADO'])->assertOk();
        $this->as($ownerToken)->patchJson("/api/redemptions/{$delivered}/status", ['estado' => 'COMPLETADO'])->assertOk();

        $statisticsBefore = $this->as($ownerToken)->getJson('/api/statistics')->assertOk()->json('data');
        $clientsBefore = collect($this->as($ownerToken)->getJson('/api/business-clients')->assertOk()->json('data'));
        $rowBefore = $clientsBefore->firstWhere('usuario_id', $maria->id);
        $this->assertSame('maria@example.com', $rowBefore['correo']);
        $this->assertFalse($rowBefore['eliminada']);

        $generalToken = $this->tokenFor($this->general, 'panel');
        $this->assertSame(2, $this->as($generalToken)->getJson('/api/statistics')->assertOk()->json('data.clientes_registrados'));

        $this->deleteAccount($maria);

        // Las estadisticas del negocio son las mismas: puntos, canjes y clientes activos salen del historial.
        $this->assertSame($statisticsBefore, $this->as($ownerToken)->getJson('/api/statistics')->assertOk()->json('data'));

        // En la lista de clientes sigue la fila, con sus visitas y puntos, como "Cuenta eliminada" y sin correo.
        $clientsAfter = collect($this->as($ownerToken)->getJson('/api/business-clients')->assertOk()->json('data'));
        $this->assertCount($clientsBefore->count(), $clientsAfter);
        $rowAfter = $clientsAfter->firstWhere('usuario_id', $maria->id);
        $this->assertSame(User::DELETED_NAME, $rowAfter['nombre']);
        $this->assertNull($rowAfter['correo']);
        $this->assertTrue($rowAfter['eliminada']);
        $this->assertSame($rowBefore['puntos_ganados'], $rowAfter['puntos_ganados']);
        $this->assertSame($rowBefore['visitas'], $rowAfter['visitas']);
        $this->assertStringNotContainsString('cuenta-eliminada.invalid', $clientsAfter->toJson());

        // Canjes e historial de puntos del negocio muestran "Cuenta eliminada" en lugar del nombre.
        $redemption = collect($this->as($ownerToken)->getJson('/api/redemptions/business')->assertOk()->json('data'))->firstWhere('id', $delivered);
        $this->assertSame(User::DELETED_NAME, $redemption['usuario_nombre']);
        $this->assertSame('COMPLETADO', $redemption['estado']);

        $history = collect($this->as($ownerToken)->getJson('/api/points/business-history')->assertOk()->json('data'))->where('usuario_id', $maria->id);
        $this->assertNotEmpty($history);
        $this->assertSame([User::DELETED_NAME], $history->pluck('usuario_nombre')->unique()->values()->all());

        // Para el administrador general hay una cuenta registrada menos.
        $this->assertSame(1, $this->as($generalToken)->getJson('/api/statistics')->assertOk()->json('data.clientes_registrados'));
    }

    public function test_the_same_email_can_start_over_with_a_new_account(): void
    {
        $old = $this->makeClient('María López', 'maria@example.com', 500);
        $this->deleteAccount($old);

        $response = $this->postJson('/api/auth/register', $this->withCaptcha([
            'nombre' => 'María de Nuevo',
            'correo' => 'maria@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-02',
        ]))->assertCreated();

        // Es otra cuenta: empieza de cero y no hereda nada de la anterior.
        $new = User::query()->where('correo', 'maria@example.com')->firstOrFail();
        $this->assertNotSame($old->id, $new->id);
        $this->as($response->json('data.token'))->getJson('/api/points/balance')->assertOk()->assertJsonPath('data.saldo_global', 0);
        $this->assertSame(500, (int) PointMovement::query()->where('usuario_id', $old->id)->sum('cantidad'));
    }

    public function test_only_clients_delete_their_own_account_and_attempts_are_limited(): void
    {
        // Las cuentas del panel las administra el administrador general: no se eliminan por aqui.
        foreach ([$this->owner, $this->general] as $administrator) {
            $this->as($this->tokenFor($administrator, 'panel'))
                ->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])
                ->assertStatus(403);
            $this->assertFalse($administrator->fresh()->isDeleted());
        }

        $this->resetAuth();
        $this->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])->assertStatus(401);

        // Con una sesion ajena no se pueden probar contraseñas sin limite: 5 intentos por minuto.
        $client = $this->makeClient('María López', 'maria@example.com', 0);
        $token = $this->tokenFor($client);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->as($token)->postJson('/api/profile/delete', ['password_actual' => 'Intento'.$attempt.'!', 'confirmacion' => true])->assertStatus(422);
        }
        $this->as($token)->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])
            ->assertStatus(429)
            ->assertJsonPath('success', false);
        $this->assertFalse($client->fresh()->isDeleted());

        $this->travel(61)->seconds();
        $this->as($token)->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])->assertOk();
        $this->assertTrue($client->fresh()->isDeleted());
    }

    private function deleteAccount(User $client): void
    {
        $this->as($this->tokenFor($client))
            ->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])
            ->assertOk();

        $this->resetAuth();
    }

    private function redeem(string $token, Reward $reward): int
    {
        return (int) $this->as($token)->postJson('/api/redemptions', ['recompensa_id' => $reward->id])->assertCreated()->json('data.canje.id');
    }

    // Inicia sesion de verdad (no Sanctum::actingAs): asi se puede comprobar que el token deja de servir.
    private function tokenFor(User $user, string $app = 'cliente'): string
    {
        // El panel pide ademas el codigo de la app de autenticacion.
        if ($app === 'panel') {
            return $this->panelToken($user, self::PASSWORD);
        }

        $this->resetAuth();

        return $this->postJson('/api/auth/login', ['correo' => $user->correo, 'password' => self::PASSWORD, 'app' => $app])
            ->assertOk()
            ->json('data.token');
    }

    // Cada peticion vuelve a identificar la sesion: en una prueba la aplicacion recuerda al ultimo usuario.
    private function as(string $token): static
    {
        $this->resetAuth();

        return $this->withToken($token);
    }

    // Deja la peticion siguiente sin usuario en memoria: se identifica solo con lo que mande (token o nada).
    private function resetAuth(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->withoutToken();
    }

    private function seedLevelsAndIsland(): void
    {
        BattlePassTier::query()->create(['nivel' => 2, 'puntos_requeridos' => 20, 'puntos_bono' => 5]);
        IslandElement::query()->create(['nombre' => 'Casa de Madera', 'categoria' => 'ESTRUCTURA', 'nivel_requerido' => 1, 'estado' => true]);
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('yo.png', base64_decode(self::PNG));
    }

    private function makeReward(string $name, int $points, int $stock): Reward
    {
        return Reward::query()->create([
            'negocio_id' => $this->business->id,
            'nombre' => $name,
            'puntos_requeridos' => $points,
            'cantidad_disponible' => $stock,
            'estado' => true,
        ]);
    }

    // Cliente con el correo verificado y puntos ganados en el negocio de la prueba.
    private function makeClient(string $name, string $email, int $points): User
    {
        $client = $this->makeUser($this->clienteRole, $name, $email);

        if ($points > 0) {
            PointMovement::query()->create([
                'usuario_id' => $client->id,
                'negocio_id' => $this->business->id,
                'cantidad' => $points,
                'tipo' => 'GANANCIA',
                'fecha' => now(),
            ]);
        }

        return $client;
    }

    private function makeUser(Role $role, string $name, string $email, ?int $businessId = null): User
    {
        return $this->verified(User::query()->create([
            'nombre' => $name,
            'correo' => $email,
            'password' => self::PASSWORD,
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]));
    }
}
