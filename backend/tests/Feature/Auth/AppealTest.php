<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\AppealController;
use App\Models\Appeal;
use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AppealResolvedNotification;
use App\Services\AppealService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * Apelacion de una suspension: quien no puede entrar (cuenta desactivada o negocio suspendido) la envia desde la
 * pantalla de acceso con su correo y su contraseña, y el administrador general la acepta o la rechaza.
 */
class AppealTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123';
    private const INVALID = 'Credenciales inválidas.';
    private const INACTIVE = 'Usuario inactivo.';
    private const SUSPENDED = 'Tu negocio está suspendido. Comunícate con el administrador general.';
    private const RETIRED = 'Tu negocio fue dado de baja. Comunícate con el administrador general.';
    private const MESSAGE = 'Creo que se desactivó por error: no he incumplido los términos.';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;
    private User $general;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);
        $this->business = Business::query()->create(['nombre' => 'Cafetería', 'estado' => true, 'fecha_registro' => now()]);
        $this->general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
    }

    public function test_a_blocked_login_says_whether_the_suspension_can_be_appealed(): void
    {
        $this->makeUser($this->clienteRole, 'activo@example.com');
        $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->business->update(['estado' => false]);

        $this->login('cliente@example.com', 'cliente')
            ->assertStatus(422)
            ->assertJsonPath('message', self::INACTIVE)
            ->assertJsonPath('errors.correo.0', self::INACTIVE)
            ->assertJsonPath('data.bloqueo.tipo', 'CUENTA')
            ->assertJsonPath('data.bloqueo.negocio', null)
            ->assertJsonPath('data.bloqueo.puede_apelar', true)
            ->assertJsonPath('data.bloqueo.apelar_desde', null)
            ->assertJsonPath('data.bloqueo.apelacion', null)
            ->assertJsonMissingPath('data.token');

        $this->login('negocio@example.com', 'panel')
            ->assertStatus(422)
            ->assertJsonPath('errors.correo.0', self::SUSPENDED)
            ->assertJsonPath('data.bloqueo.tipo', 'NEGOCIO')
            ->assertJsonPath('data.bloqueo.negocio', 'Cafetería')
            ->assertJsonPath('data.bloqueo.puede_apelar', true)
            ->assertJsonPath('data.bloqueo.apelacion', null);

        // Con la contrasena mal no se dice nada de la suspension: responde igual que un correo que no existe.
        foreach (['cliente@example.com' => 'cliente', 'negocio@example.com' => 'panel', 'nadie@example.com' => 'cliente'] as $email => $app) {
            $this->login($email, $app, 'Incorrecta123')
                ->assertStatus(422)
                ->assertJsonPath('errors.correo.0', self::INVALID)
                ->assertJsonMissingPath('data');
        }

        // Quien si puede entrar no recibe nada de esto.
        $this->login('activo@example.com', 'cliente')->assertOk()->assertJsonMissingPath('data.bloqueo');
    }

    public function test_a_definitive_removal_cannot_be_appealed(): void
    {
        // Al dar de baja un negocio se borran las cuentas de sus administradores; esta queda solo para la prueba.
        $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->business->update(['estado' => false, 'fecha_baja' => now()]);

        $this->login('negocio@example.com', 'panel')
            ->assertStatus(422)
            ->assertJsonPath('errors.correo.0', self::RETIRED)
            ->assertJsonPath('data.bloqueo', null);

        $this->appeal('negocio@example.com')
            ->assertStatus(422)
            ->assertJsonPath('errors.apelacion.0', AppealService::NOT_APPEALABLE);

        $this->assertDatabaseCount('apelaciones', 0);
    }

    public function test_a_deactivated_client_appeals_from_the_access_screen(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);

        $this->appeal('cliente@example.com', '   '.self::MESSAGE.'   ')
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', AppealController::SENT_MESSAGE)
            ->assertJsonPath('data.bloqueo.tipo', 'CUENTA')
            ->assertJsonPath('data.bloqueo.puede_apelar', false)
            ->assertJsonPath('data.bloqueo.apelacion.estado', 'PENDIENTE')
            ->assertJsonPath('data.bloqueo.apelacion.respuesta', null)
            ->assertJsonMissingPath('data.token');

        $this->assertDatabaseHas('apelaciones', [
            'usuario_id' => $client->id,
            'tipo' => 'CUENTA',
            'negocio_id' => null,
            'mensaje' => self::MESSAGE,
            'estado' => 'PENDIENTE',
            'vigente' => true,
            'resuelta_por' => null,
        ]);

        // Apelar no abre ninguna sesion ni reactiva nada.
        $this->assertSame(0, $client->tokens()->count());
        $this->assertFalse($client->fresh()->estado);

        // Al volver a intentar entrar ve que su apelacion sigue en revision, y no puede mandar otra.
        $this->login('cliente@example.com', 'cliente')
            ->assertStatus(422)
            ->assertJsonPath('data.bloqueo.puede_apelar', false)
            ->assertJsonPath('data.bloqueo.apelacion.estado', 'PENDIENTE');

        $this->appeal('cliente@example.com')
            ->assertStatus(422)
            ->assertJsonPath('errors.apelacion.0', AppealService::ALREADY_PENDING);

        $this->assertDatabaseCount('apelaciones', 1);
    }

    public function test_an_appeal_needs_the_right_credentials_and_a_real_suspension(): void
    {
        $this->makeUser($this->clienteRole, 'activo@example.com');
        $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);

        // Sin la contrasena correcta responde como el inicio de sesion: no revela si la cuenta existe o esta suspendida.
        $this->appeal('cliente@example.com', self::MESSAGE, 'Incorrecta123')->assertStatus(422)->assertJsonPath('errors.correo.0', self::INVALID);
        $this->appeal('nadie@example.com')->assertStatus(422)->assertJsonPath('errors.correo.0', self::INVALID);

        // Una cuenta que puede entrar no tiene nada que apelar.
        $this->appeal('activo@example.com')->assertStatus(422)->assertJsonPath('errors.apelacion.0', AppealService::NOT_SUSPENDED);

        $this->appeal('cliente@example.com', '')->assertStatus(422)->assertJsonPath('errors.mensaje.0', 'Explica por qué pides que se revise.');
        $this->appeal('cliente@example.com', 'Muy corto')->assertStatus(422)->assertJsonValidationErrors(['mensaje']);
        $this->appeal('cliente@example.com', str_repeat('a', 1001))->assertStatus(422)->assertJsonPath('errors.mensaje.0', 'El mensaje no puede tener más de 1000 caracteres.');
        $this->postJson('/api/auth/appeals', ['mensaje' => self::MESSAGE])->assertStatus(422)->assertJsonValidationErrors(['correo', 'password']);

        $this->assertDatabaseCount('apelaciones', 0);
    }

    public function test_a_suspended_business_has_one_appeal_for_all_its_administrators(): void
    {
        $owner = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $this->makeUser($this->adminNegocioRole, 'socio@example.com', $this->business->id);
        $other = Business::query()->create(['nombre' => 'Panadería', 'estado' => false, 'fecha_registro' => now()]);
        $this->makeUser($this->adminNegocioRole, 'panaderia@example.com', $other->id);

        $this->asGeneral()->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => false])->assertOk();

        $this->appeal('dueno@example.com')
            ->assertCreated()
            ->assertJsonPath('data.bloqueo.tipo', 'NEGOCIO')
            ->assertJsonPath('data.bloqueo.negocio', 'Cafetería')
            ->assertJsonPath('data.bloqueo.apelacion.estado', 'PENDIENTE');

        $this->assertDatabaseHas('apelaciones', ['usuario_id' => $owner->id, 'tipo' => 'NEGOCIO', 'negocio_id' => $this->business->id, 'estado' => 'PENDIENTE']);

        // Su socio ve la misma apelacion y no puede mandar otra por el mismo negocio.
        $this->login('socio@example.com', 'panel')
            ->assertStatus(422)
            ->assertJsonPath('data.bloqueo.puede_apelar', false)
            ->assertJsonPath('data.bloqueo.apelacion.estado', 'PENDIENTE');
        $this->appeal('socio@example.com')->assertStatus(422)->assertJsonPath('errors.apelacion.0', AppealService::ALREADY_PENDING);

        // La de otro negocio suspendido va aparte.
        $this->appeal('panaderia@example.com')->assertCreated()->assertJsonPath('data.bloqueo.negocio', 'Panadería');

        $this->assertDatabaseCount('apelaciones', 2);
    }

    public function test_only_the_general_administrator_sees_and_resolves_appeals(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $active = $this->makeUser($this->clienteRole, 'activo@example.com');
        $admin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->appeal('cliente@example.com')->assertCreated();
        $appeal = Appeal::query()->firstOrFail();

        $this->resetAuth();
        $this->getJson('/api/admin/appeals')->assertStatus(401);
        $this->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'ACEPTADA'])->assertStatus(401);

        foreach ([$active, $admin] as $user) {
            $token = $user->createToken('prueba')->plainTextToken;
            $this->withFreshToken($token)->getJson('/api/admin/appeals')->assertStatus(403);
            $this->withFreshToken($token)->getJson('/api/admin/appeals/summary')->assertStatus(403);
            $this->withFreshToken($token)->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'ACEPTADA'])->assertStatus(403);
        }

        $this->assertSame('PENDIENTE', $appeal->fresh()->estado);
        $this->assertFalse($client->fresh()->estado);

        $this->asGeneral()->getJson('/api/admin/appeals/summary')->assertOk()->assertJsonPath('data.pendientes', 1);

        $this->asGeneral()->getJson('/api/admin/appeals?estado=PENDIENTE')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $appeal->id)
            ->assertJsonPath('data.0.tipo', 'CUENTA')
            ->assertJsonPath('data.0.estado', 'PENDIENTE')
            ->assertJsonPath('data.0.mensaje', self::MESSAGE)
            ->assertJsonPath('data.0.usuario.correo', 'cliente@example.com')
            ->assertJsonPath('data.0.usuario.rol', 'CLIENTE')
            ->assertJsonPath('data.0.negocio', null)
            ->assertJsonPath('data.0.resuelta_por', null);

        $this->asGeneral()->getJson('/api/admin/appeals?estado=RESUELTA')->assertOk()->assertJsonCount(0, 'data');

        foreach ([[], ['estado' => 'PENDIENTE'], ['estado' => 'OTRA']] as $payload) {
            $this->asGeneral()->patchJson('/api/admin/appeals/'.$appeal->id.'/status', $payload)->assertStatus(422)->assertJsonValidationErrors(['estado']);
        }
        $this->asGeneral()->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'RECHAZADA', 'respuesta' => str_repeat('a', 1001)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['respuesta']);
        $this->asGeneral()->patchJson('/api/admin/appeals/999999/status', ['estado' => 'ACEPTADA'])->assertStatus(404);

        $this->assertSame('PENDIENTE', $appeal->fresh()->estado);
    }

    public function test_accepting_an_account_appeal_reactivates_the_account_and_emails_the_answer(): void
    {
        Notification::fake();
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $this->appeal('cliente@example.com')->assertCreated();
        $appeal = Appeal::query()->firstOrFail();

        $this->asGeneral()->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'ACEPTADA', 'respuesta' => '  Fue un error nuestro.  '])
            ->assertOk()
            ->assertJsonPath('message', AppealController::ACCEPTED_MESSAGE)
            ->assertJsonPath('data.estado', 'ACEPTADA')
            ->assertJsonPath('data.respuesta', 'Fue un error nuestro.')
            ->assertJsonPath('data.resuelta_por', $this->general->nombre)
            ->assertJsonPath('data.correo_enviado', true);

        $this->assertTrue($client->fresh()->estado);
        $this->assertDatabaseHas('apelaciones', ['id' => $appeal->id, 'estado' => 'ACEPTADA', 'vigente' => false, 'resuelta_por' => $this->general->id]);
        $this->assertNotNull($appeal->fresh()->resuelta_en);

        Notification::assertSentTo($client, AppealResolvedNotification::class, fn ($notification) => $notification->locale === 'es' && $notification->appeal->is($appeal));
        Notification::assertCount(1);

        // Ya puede entrar, y la apelacion deja de estar pendiente para el administrador general.
        $this->login('cliente@example.com', 'cliente')->assertOk();
        $this->asGeneral()->getJson('/api/admin/appeals/summary')->assertOk()->assertJsonPath('data.pendientes', 0);
        $this->asGeneral()->getJson('/api/admin/appeals?estado=RESUELTA')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.estado', 'ACEPTADA');

        // Una apelacion resuelta no se vuelve a resolver.
        $this->asGeneral()->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'RECHAZADA'])
            ->assertStatus(422)
            ->assertJsonPath('message', AppealService::ALREADY_RESOLVED);
        $this->assertTrue($client->fresh()->estado);
        Notification::assertCount(1);
    }

    public function test_accepting_a_business_appeal_reactivates_the_business(): void
    {
        Notification::fake();
        $owner = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $partner = $this->makeUser($this->adminNegocioRole, 'socio@example.com', $this->business->id);
        $this->asGeneral()->patchJson('/api/businesses/'.$this->business->id.'/status', ['estado' => false])->assertOk();
        $this->appeal('dueno@example.com')->assertCreated();
        $appeal = Appeal::query()->firstOrFail();

        $this->asGeneral()->getJson('/api/admin/appeals?estado=PENDIENTE')
            ->assertOk()
            ->assertJsonPath('data.0.tipo', 'NEGOCIO')
            ->assertJsonPath('data.0.negocio.nombre', 'Cafetería')
            ->assertJsonPath('data.0.negocio.situacion', 'SUSPENDIDO')
            ->assertJsonPath('data.0.usuario.rol', 'ADMINISTRADOR_NEGOCIO');

        $this->asGeneral()->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'ACEPTADA'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'ACEPTADA')
            ->assertJsonPath('data.respuesta', null)
            ->assertJsonPath('data.negocio.situacion', 'ACTIVO')
            ->assertJsonPath('data.correo_enviado', true);

        $this->assertTrue($this->business->fresh()->estado);
        $this->assertDatabaseHas('apelaciones', ['id' => $appeal->id, 'estado' => 'ACEPTADA', 'vigente' => false]);

        // El correo va a quien apelo; los dos administradores vuelven a entrar al panel.
        Notification::assertSentTo($owner, AppealResolvedNotification::class);
        Notification::assertNotSentTo($partner, AppealResolvedNotification::class);
        $this->login('dueno@example.com', 'panel')->assertOk();
        $this->login('socio@example.com', 'panel')->assertOk();
    }

    public function test_rejecting_keeps_the_suspension_and_allows_another_appeal_after_seven_days(): void
    {
        Notification::fake();
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $this->appeal('cliente@example.com')->assertCreated();
        $appeal = Appeal::query()->firstOrFail();

        $this->asGeneral()->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'RECHAZADA', 'respuesta' => 'Se detectaron códigos que no eran de compras tuyas.'])
            ->assertOk()
            ->assertJsonPath('message', AppealController::REJECTED_MESSAGE)
            ->assertJsonPath('data.estado', 'RECHAZADA')
            ->assertJsonPath('data.correo_enviado', true);

        $this->assertFalse($client->fresh()->estado);
        $this->assertDatabaseHas('apelaciones', ['id' => $appeal->id, 'estado' => 'RECHAZADA', 'vigente' => true, 'resuelta_por' => $this->general->id]);
        Notification::assertSentTo($client, AppealResolvedNotification::class);

        // En la pantalla de acceso ve el rechazo, la respuesta y desde cuando puede volver a apelar.
        $response = $this->login('cliente@example.com', 'cliente')
            ->assertStatus(422)
            ->assertJsonPath('errors.correo.0', self::INACTIVE)
            ->assertJsonPath('data.bloqueo.puede_apelar', false)
            ->assertJsonPath('data.bloqueo.apelacion.estado', 'RECHAZADA')
            ->assertJsonPath('data.bloqueo.apelacion.respuesta', 'Se detectaron códigos que no eran de compras tuyas.');
        $this->assertNotNull($response->json('data.bloqueo.apelar_desde'));

        $this->appeal('cliente@example.com')
            ->assertStatus(422)
            ->assertJsonPath('errors.apelacion.0', 'Tu apelación anterior fue rechazada. Podrás enviar otra en 7 días.');

        $this->travel(6)->days();
        $this->appeal('cliente@example.com')
            ->assertStatus(422)
            ->assertJsonPath('errors.apelacion.0', 'Tu apelación anterior fue rechazada. Podrás enviar otra en 1 día.');

        // Pasados los 7 dias sigue viendo el rechazo, pero ya puede mandar otra.
        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->login('cliente@example.com', 'cliente')
            ->assertStatus(422)
            ->assertJsonPath('data.bloqueo.puede_apelar', true)
            ->assertJsonPath('data.bloqueo.apelar_desde', null)
            ->assertJsonPath('data.bloqueo.apelacion.estado', 'RECHAZADA');

        $this->appeal('cliente@example.com', 'Vuelvo a pedir que lo revisen: adjunté las pruebas por correo.')
            ->assertCreated()
            ->assertJsonPath('data.bloqueo.puede_apelar', false)
            ->assertJsonPath('data.bloqueo.apelacion.estado', 'PENDIENTE');

        $this->assertDatabaseCount('apelaciones', 2);
        $this->asGeneral()->getJson('/api/admin/appeals/summary')->assertOk()->assertJsonPath('data.pendientes', 1);
    }

    public function test_reactivating_from_the_panel_closes_the_pending_appeal(): void
    {
        Notification::fake();
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $inactiveAdmin = $this->makeUser($this->adminNegocioRole, 'inactivo@example.com', $this->business->id, active: false);
        $other = Business::query()->create(['nombre' => 'Panadería', 'estado' => false, 'fecha_registro' => now()]);
        $this->makeUser($this->adminNegocioRole, 'panaderia@example.com', $other->id);

        $this->appeal('cliente@example.com')->assertCreated();
        $this->appeal('inactivo@example.com')->assertCreated();
        $this->appeal('panaderia@example.com')->assertCreated();
        $this->asGeneral()->getJson('/api/admin/appeals/summary')->assertJsonPath('data.pendientes', 3);

        // Reactivar por las pantallas de siempre da la apelacion por aceptada, sin autor y sin correo.
        $this->asGeneral()->patchJson('/api/users/'.$client->id.'/status', ['estado' => true])->assertOk();
        $this->asGeneral()->patchJson('/api/admin/administrators/'.$inactiveAdmin->id.'/status', ['estado' => true])->assertOk();
        $this->asGeneral()->patchJson('/api/businesses/'.$other->id.'/status', ['estado' => true])->assertOk();

        $this->assertSame(3, Appeal::query()->where('estado', 'ACEPTADA')->where('vigente', false)->whereNull('resuelta_por')->whereNotNull('resuelta_en')->count());
        $this->asGeneral()->getJson('/api/admin/appeals/summary')->assertJsonPath('data.pendientes', 0);
        Notification::assertNothingSent();

        $this->login('cliente@example.com', 'cliente')->assertOk();
        $this->login('inactivo@example.com', 'panel')->assertOk();
        $this->login('panaderia@example.com', 'panel')->assertOk();
    }

    public function test_a_new_suspension_starts_without_previous_appeals(): void
    {
        Notification::fake();
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $this->appeal('cliente@example.com')->assertCreated();
        $rejected = Appeal::query()->firstOrFail();
        $this->asGeneral()->patchJson('/api/admin/appeals/'.$rejected->id.'/status', ['estado' => 'RECHAZADA'])->assertOk();

        // El administrador general la reactiva de todos modos y, dias despues, la vuelve a desactivar.
        $this->asGeneral()->patchJson('/api/users/'.$client->id.'/status', ['estado' => true])->assertOk();
        $this->assertDatabaseHas('apelaciones', ['id' => $rejected->id, 'estado' => 'RECHAZADA', 'vigente' => false]);
        $this->travel(2)->days();
        $this->asGeneral()->patchJson('/api/users/'.$client->id.'/status', ['estado' => false])->assertOk();

        // El rechazo de la suspension anterior no cuenta: ni se muestra ni hace esperar los 7 dias.
        $this->login('cliente@example.com', 'cliente')
            ->assertStatus(422)
            ->assertJsonPath('data.bloqueo.puede_apelar', true)
            ->assertJsonPath('data.bloqueo.apelacion', null);
        $this->appeal('cliente@example.com')->assertCreated()->assertJsonPath('data.bloqueo.apelacion.estado', 'PENDIENTE');
    }

    public function test_the_answer_email_is_in_spanish_and_goes_to_whoever_appealed(): void
    {
        // Sin Notification::fake: el correo pasa por el mailer de pruebas ("array"), como pasaria por el real.
        $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $this->business->update(['estado' => false]);
        $this->appeal('cliente@example.com')->assertCreated();
        $this->appeal('dueno@example.com')->assertCreated();
        [$accountAppeal, $businessAppeal] = Appeal::query()->orderBy('id')->get()->all();

        $this->asGeneral()->patchJson('/api/admin/appeals/'.$accountAppeal->id.'/status', ['estado' => 'RECHAZADA', 'respuesta' => 'La cuenta se usó desde varios teléfonos.'])->assertOk();
        $this->asGeneral()->patchJson('/api/admin/appeals/'.$businessAppeal->id.'/status', ['estado' => 'ACEPTADA'])->assertOk();

        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);

        $rejected = $messages[0]->getOriginalMessage();
        $this->assertSame('cliente@example.com', $messages[0]->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame('Respuesta a tu apelación en Pase de Batalla', $rejected->getSubject());
        $this->assertStringContainsString('la suspensión de tu cuenta de Pase de Batalla se mantiene', $rejected->getTextBody());
        $this->assertStringContainsString('La cuenta se usó desde varios teléfonos.', $rejected->getTextBody());
        $this->assertStringContainsString('cuando pasen 7 días', $rejected->getTextBody());

        $accepted = $messages[1]->getOriginalMessage();
        $this->assertSame('dueno@example.com', $messages[1]->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame('Tu apelación en Pase de Batalla fue aceptada', $accepted->getSubject());
        $this->assertStringContainsString('Cafetería volvió a estar activo', $accepted->getTextBody());
        $this->assertStringNotContainsString('Respuesta del administrador', $accepted->getTextBody());

        foreach ([$rejected, $accepted] as $mail) {
            $this->assertStringNotContainsString('Regards', $mail->getTextBody());
            $this->assertStringNotContainsString('All rights reserved', $mail->getTextBody());
        }
    }

    public function test_the_decision_stands_even_if_the_email_cannot_be_sent(): void
    {
        Exceptions::fake();
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $this->appeal('cliente@example.com')->assertCreated();
        $appeal = Appeal::query()->firstOrFail();
        $this->useBrokenMailServer();

        $this->asGeneral()->patchJson('/api/admin/appeals/'.$appeal->id.'/status', ['estado' => 'ACEPTADA'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'ACEPTADA')
            ->assertJsonPath('data.correo_enviado', false);

        Exceptions::assertReported(TransportException::class);
        $this->assertTrue($client->fresh()->estado);
        $this->login('cliente@example.com', 'cliente')->assertOk();
    }

    public function test_appeals_are_deleted_with_the_account_and_with_the_business(): void
    {
        Notification::fake();
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);
        $admin = $this->makeUser($this->adminNegocioRole, 'dueno@example.com', $this->business->id);
        $this->business->update(['estado' => false]);
        $this->appeal('cliente@example.com')->assertCreated();
        $this->appeal('dueno@example.com')->assertCreated();
        $accountAppeal = Appeal::query()->where('usuario_id', $client->id)->firstOrFail();

        // El cliente recupera su cuenta y despues la elimina: su apelacion (con su mensaje) no se conserva.
        $this->asGeneral()->patchJson('/api/admin/appeals/'.$accountAppeal->id.'/status', ['estado' => 'ACEPTADA'])->assertOk();
        $token = $this->login('cliente@example.com', 'cliente')->assertOk()->json('data.token');
        $this->withFreshToken($token)->postJson('/api/profile/delete', ['password_actual' => self::PASSWORD, 'confirmacion' => true])->assertOk();
        $this->assertDatabaseMissing('apelaciones', ['usuario_id' => $client->id]);
        $this->assertDatabaseHas('apelaciones', ['usuario_id' => $admin->id, 'estado' => 'PENDIENTE']);

        // Al dar de baja el negocio se borran las cuentas de sus administradores y, con ellas, su apelacion.
        $this->asGeneral()->postJson('/api/businesses/'.$this->business->id.'/baja', ['confirmacion' => 'Cafetería'])->assertOk();
        $this->assertDatabaseCount('apelaciones', 0);
        $this->asGeneral()->getJson('/api/admin/appeals/summary')->assertOk()->assertJsonPath('data.pendientes', 0);
    }

    public function test_appeals_share_the_attempt_limit_of_the_login(): void
    {
        $this->makeUser($this->clienteRole, 'cliente@example.com', active: false);

        // 5 intentos por minuto para un mismo correo, sumando inicios de sesion y apelaciones.
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->appeal('cliente@example.com', self::MESSAGE, 'Incorrecta123', keepLimits: true)->assertStatus(422);
        }
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $this->login('cliente@example.com', 'cliente', 'Incorrecta123', keepLimits: true)->assertStatus(422);
        }

        $this->appeal('cliente@example.com', self::MESSAGE, self::PASSWORD, keepLimits: true)
            ->assertStatus(429)
            ->assertJsonPath('success', false);
        $this->login('cliente@example.com', 'cliente', self::PASSWORD, keepLimits: true)->assertStatus(429);

        $this->assertDatabaseCount('apelaciones', 0);
    }

    // Las pruebas hacen muchas peticiones seguidas con el mismo correo: salvo en la del limite, se empieza de cero.
    private function login(string $email, string $app, string $password = self::PASSWORD, bool $keepLimits = false): TestResponse
    {
        $this->resetAuth();
        if (! $keepLimits) {
            Cache::flush();
        }

        return $this->postJson('/api/auth/login', ['correo' => $email, 'password' => $password, 'app' => $app]);
    }

    private function appeal(string $email, string $message = self::MESSAGE, string $password = self::PASSWORD, bool $keepLimits = false): TestResponse
    {
        $this->resetAuth();
        if (! $keepLimits) {
            Cache::flush();
        }

        return $this->postJson('/api/auth/appeals', ['correo' => $email, 'password' => $password, 'mensaje' => $message]);
    }

    // Peticion siguiente con la sesion del administrador general.
    private function asGeneral(): static
    {
        return $this->withFreshToken($this->general->createToken('panel')->plainTextToken);
    }

    private function makeUser(Role $role, string $email, ?int $businessId = null, bool $active = true): User
    {
        return User::query()->create([
            'nombre' => 'Usuario '.$email,
            'correo' => $email,
            'password' => self::PASSWORD,
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => $active,
            'fecha_registro' => now(),
        ]);
    }

    // Cada peticion de la prueba empieza sin usuario en memoria, como una peticion real.
    private function resetAuth(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->withoutToken();
    }

    private function withFreshToken(string $token): static
    {
        $this->resetAuth();

        return $this->withToken($token);
    }

    // Deja como mailer por defecto uno cuyo servidor siempre falla, como un SMTP caido o con credenciales malas.
    private function useBrokenMailServer(): void
    {
        Mail::extend('caido', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Servidor de correo de prueba caído.');
            }

            public function __toString(): string
            {
                return 'caido://';
            }
        });

        config(['mail.mailers.caido' => ['transport' => 'caido'], 'mail.default' => 'caido']);
    }
}
