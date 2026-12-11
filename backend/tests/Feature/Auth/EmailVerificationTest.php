<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Requests\Auth\VerifyEmailCodeRequest;
use App\Models\Business;
use App\Models\EmailVerificationCode;
use App\Models\PointMovement;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Role;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\EmailVerificationCodeNotification;
use App\Services\EmailVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * Verificacion del correo de las cuentas de cliente con un codigo de 6 digitos.
 * Sin verificar se puede entrar y ganar puntos; lo unico bloqueado es canjear recompensas.
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);
    }

    public function test_registering_sends_the_code_and_the_account_starts_unverified(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/auth/register', $this->registration('nueva@example.com'))
            ->assertCreated()
            ->assertJsonPath('data.user.correo_verificado', false)
            ->assertJsonPath('data.verificacion.codigo_enviado', true);

        $user = User::query()->where('correo', 'nueva@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());

        $code = $this->sentCode($user);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        Notification::assertSentTo($user, EmailVerificationCodeNotification::class, fn ($notification) => $notification->locale === 'es');
        Notification::assertCount(1);

        // En la base queda el hash del codigo, nunca el codigo; y la respuesta tampoco lo trae.
        $record = EmailVerificationCode::query()->where('usuario_id', $user->id)->firstOrFail();
        $this->assertSame('nueva@example.com', $record->correo);
        $this->assertNotSame($code, $record->codigo);
        $this->assertStringNotContainsString($code, $response->getContent());
        $this->assertSame(0, $record->intentos);
    }

    public function test_the_code_email_is_in_spanish_and_goes_to_the_account_email(): void
    {
        // Sin Notification::fake: el correo pasa por el mailer de pruebas ("array"), como pasaria por el real.
        $this->postJson('/api/auth/register', $this->registration('nueva@example.com'))->assertCreated();

        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame('nueva@example.com', $messages[0]->getEnvelope()->getRecipients()[0]->getAddress());

        $mail = $messages[0]->getOriginalMessage();
        $this->assertSame('Tu código de verificación de Pase de Batalla', $mail->getSubject());

        $body = $mail->getTextBody();
        $this->assertMatchesRegularExpression('/\b\d{6}\b/', $body);
        $this->assertStringContainsString('Vence en '.EmailVerificationService::CODE_MINUTES.' minutos', $body);
        $this->assertStringNotContainsString('Regards', $body);
        $this->assertStringNotContainsString('All rights reserved', $body);
    }

    public function test_the_account_is_created_even_if_the_code_email_cannot_be_sent(): void
    {
        Exceptions::fake();
        $this->useBrokenMailServer();

        $this->postJson('/api/auth/register', $this->registration('nueva@example.com'))
            ->assertCreated()
            ->assertJsonPath('data.user.correo_verificado', false)
            ->assertJsonPath('data.verificacion.codigo_enviado', false);

        Exceptions::assertReported(TransportException::class);

        // El codigo que no salio no se queda guardado: se puede pedir otro de inmediato.
        $user = User::query()->where('correo', 'nueva@example.com')->firstOrFail();
        $this->assertDatabaseMissing('codigos_verificacion_correo', ['usuario_id' => $user->id]);

        Sanctum::actingAs($user);

        // Mientras el servidor de correo siga caido se dice que no se pudo, sin dejar la espera entre envios.
        $this->postJson('/api/auth/email/code')
            ->assertStatus(503)
            ->assertJsonPath('message', AuthController::MAIL_FAILED_MESSAGE);
        $this->assertDatabaseMissing('codigos_verificacion_correo', ['usuario_id' => $user->id]);

        config(['mail.default' => 'array']);
        $this->postJson('/api/auth/email/code')
            ->assertOk()
            ->assertJsonPath('message', EmailVerificationController::SENT_MESSAGE);
        $this->assertDatabaseHas('codigos_verificacion_correo', ['usuario_id' => $user->id]);
    }

    public function test_the_right_code_verifies_the_account_and_cannot_be_used_twice(): void
    {
        Notification::fake();
        $client = $this->makeClient('cliente@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/auth/email/code')
            ->assertOk()
            ->assertJsonPath('data.correo', 'cliente@example.com')
            ->assertJsonPath('data.reenviar_en', EmailVerificationService::RESEND_SECONDS)
            ->assertJsonPath('data.vigencia_minutos', EmailVerificationService::CODE_MINUTES);

        $code = $this->sentCode($client);

        $this->postJson('/api/auth/email/verify', ['codigo' => $code])
            ->assertOk()
            ->assertJsonPath('message', EmailVerificationController::VERIFIED_MESSAGE)
            ->assertJsonPath('data.correo_verificado', true);

        $this->assertTrue($client->fresh()->hasVerifiedEmail());
        $this->assertDatabaseMissing('codigos_verificacion_correo', ['usuario_id' => $client->id]);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.correo_verificado', true);

        // Ya verificada: repetir el codigo o pedir otro no cambia nada ni manda mas correos.
        $this->postJson('/api/auth/email/verify', ['codigo' => $code])
            ->assertOk()
            ->assertJsonPath('message', EmailVerificationController::ALREADY_VERIFIED_MESSAGE);
        $this->postJson('/api/auth/email/code')
            ->assertOk()
            ->assertJsonPath('message', EmailVerificationController::ALREADY_VERIFIED_MESSAGE)
            ->assertJsonPath('data.correo_verificado', true);

        Notification::assertCount(1);
    }

    public function test_wrong_codes_are_counted_and_the_code_dies_after_five(): void
    {
        Notification::fake();
        $client = $this->makeClient('cliente@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/auth/email/code')->assertOk();
        $code = $this->sentCode($client);
        $wrong = $code === '000000' ? '111111' : '000000';

        // Lo que no son 6 digitos ni siquiera cuenta como intento.
        foreach (['12345', '1234567', 'abcdef'] as $invalid) {
            $this->postJson('/api/auth/email/verify', ['codigo' => $invalid])
                ->assertStatus(422)
                ->assertJsonPath('errors.codigo.0', VerifyEmailCodeRequest::CODE_MESSAGE);
        }
        $this->assertSame(0, $client->emailVerificationCode()->value('intentos'));

        $expected = [
            'El código no es correcto. Te quedan 4 intentos.',
            'El código no es correcto. Te quedan 3 intentos.',
            'El código no es correcto. Te quedan 2 intentos.',
            'El código no es correcto. Te queda 1 intento.',
            'El código no es correcto y ya no quedan intentos. Pide uno nuevo.',
        ];

        foreach ($expected as $attempt => $message) {
            $this->postJson('/api/auth/email/verify', ['codigo' => $wrong])
                ->assertStatus(422)
                ->assertJsonPath('message', $message)
                ->assertJsonPath('errors.codigo.0', $message);

            $this->assertSame($attempt + 1, $client->emailVerificationCode()->value('intentos'));
        }

        // Agotados los intentos, ni el codigo correcto sirve: hay que pedir otro.
        $this->postJson('/api/auth/email/verify', ['codigo' => $code])
            ->assertStatus(422)
            ->assertJsonPath('message', EmailVerificationService::NO_ATTEMPTS_MESSAGE);
        $this->assertFalse($client->fresh()->hasVerifiedEmail());

        // El codigo nuevo empieza con sus intentos completos.
        $this->travel(EmailVerificationService::RESEND_SECONDS + 1)->seconds();
        $this->postJson('/api/auth/email/code')->assertOk();
        $this->assertSame(0, $client->emailVerificationCode()->value('intentos'));

        $this->postJson('/api/auth/email/verify', ['codigo' => $this->sentCode($client)])->assertOk();
        $this->assertTrue($client->fresh()->hasVerifiedEmail());
    }

    public function test_an_expired_code_is_rejected(): void
    {
        Notification::fake();
        $client = $this->makeClient('cliente@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/auth/email/code')->assertOk();
        $code = $this->sentCode($client);

        // Un minuto antes de vencer todavia sirve; se comprueba con uno incorrecto para no gastarlo.
        $this->travel(EmailVerificationService::CODE_MINUTES - 1)->minutes();
        $this->postJson('/api/auth/email/verify', ['codigo' => $code === '000000' ? '111111' : '000000'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El código no es correcto. Te quedan 4 intentos.');

        $this->travel(2)->minutes();
        $this->postJson('/api/auth/email/verify', ['codigo' => $code])
            ->assertStatus(422)
            ->assertJsonPath('message', EmailVerificationService::EXPIRED_MESSAGE);

        $this->assertFalse($client->fresh()->hasVerifiedEmail());
        $this->assertDatabaseMissing('codigos_verificacion_correo', ['usuario_id' => $client->id]);

        // Sin codigo vigente se explica que hay que pedir uno.
        $this->postJson('/api/auth/email/verify', ['codigo' => $code])
            ->assertStatus(422)
            ->assertJsonPath('message', EmailVerificationService::NO_CODE_MESSAGE);
    }

    public function test_asking_for_another_code_has_to_wait_and_replaces_the_previous_one(): void
    {
        Notification::fake();
        $client = $this->makeClient('cliente@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/auth/email/code')->assertOk();
        $first = $this->sentCode($client);

        // Antes de que pase la espera no sale otro correo.
        $this->travel(20)->seconds();
        $this->postJson('/api/auth/email/code')
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.reenviar_en', EmailVerificationService::RESEND_SECONDS - 20)
            ->assertJsonPath('message', 'Ya te enviamos un código. Revisa tu correo o espera 40 segundos para pedir otro.');
        Notification::assertCount(1);

        $this->travel(EmailVerificationService::RESEND_SECONDS)->seconds();
        $this->postJson('/api/auth/email/code')->assertOk();
        Notification::assertCount(2);

        $second = $this->sentCode($client);
        $this->assertSame(1, EmailVerificationCode::query()->where('usuario_id', $client->id)->count());

        // El primero dejo de valer (salvo la casualidad de que salga el mismo numero).
        if ($first !== $second) {
            $this->postJson('/api/auth/email/verify', ['codigo' => $first])->assertStatus(422);
            $this->assertFalse($client->fresh()->hasVerifiedEmail());
        }

        $this->postJson('/api/auth/email/verify', ['codigo' => $second])->assertOk();
        $this->assertTrue($client->fresh()->hasVerifiedEmail());
    }

    public function test_an_unverified_account_can_earn_but_cannot_redeem_until_it_verifies(): void
    {
        Notification::fake();
        $business = Business::query()->create(['nombre' => 'Negocio A', 'estado' => true, 'fecha_registro' => now()]);
        $reward = Reward::query()->create([
            'negocio_id' => $business->id,
            'nombre' => 'Café',
            'puntos_requeridos' => 100,
            'cantidad_disponible' => 3,
            'estado' => true,
        ]);

        $client = $this->makeClient('cliente@example.com');
        PointMovement::query()->create(['usuario_id' => $client->id, 'negocio_id' => $business->id, 'cantidad' => 250, 'tipo' => 'GANANCIA', 'fecha' => now()]);
        Sanctum::actingAs($client);

        // Entra, ve su saldo y las recompensas como cualquier cuenta.
        $this->getJson('/api/points/balance')->assertOk()->assertJsonPath('data.saldo_global', 250);
        $this->getJson('/api/rewards')->assertOk();
        $this->getJson('/api/battle-pass/progress')->assertOk();

        $this->postJson('/api/redemptions', ['recompensa_id' => $reward->id])
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', EmailVerificationService::REQUIRED_TO_REDEEM);

        // No se movio nada: ni canje, ni puntos, ni existencias.
        $this->assertSame(0, Redemption::query()->count());
        $this->assertSame(1, PointMovement::query()->count());
        $this->assertSame(3, $reward->fresh()->cantidad_disponible);

        $this->postJson('/api/auth/email/code')->assertOk();
        $this->postJson('/api/auth/email/verify', ['codigo' => $this->sentCode($client)])->assertOk();

        $this->postJson('/api/redemptions', ['recompensa_id' => $reward->id])
            ->assertCreated()
            ->assertJsonPath('data.saldo_global', 150);
        $this->assertSame(2, $reward->fresh()->cantidad_disponible);
    }

    public function test_changing_the_email_requires_verifying_the_new_one(): void
    {
        Notification::fake();
        $client = $this->verified($this->makeClient('cliente@example.com'));
        $client->createToken('cliente');
        Sanctum::actingAs($client);

        // Cambiar solo el nombre no toca la verificacion.
        $this->putJson('/api/profile', ['nombre' => 'Otro Nombre', 'correo' => 'cliente@example.com'])
            ->assertOk()
            ->assertJsonPath('data.correo_verificado', true);
        Notification::assertNothingSent();

        $this->putJson('/api/profile', ['correo' => 'nuevo@example.com', 'password_actual' => 'Password123!'])
            ->assertOk()
            ->assertJsonPath('data.correo', 'nuevo@example.com')
            ->assertJsonPath('data.correo_verificado', false);

        // El codigo sale hacia el correo nuevo y solo sirve para ese correo.
        $client->refresh();
        $this->assertFalse($client->hasVerifiedEmail());
        $this->assertSame('nuevo@example.com', $client->emailVerificationCode()->value('correo'));
        Notification::assertSentToTimes($client, EmailVerificationCodeNotification::class, 1);

        $this->postJson('/api/auth/email/verify', ['codigo' => $this->sentCode($client)])->assertOk();
        $this->assertTrue($client->fresh()->hasVerifiedEmail());
    }

    public function test_a_code_sent_to_a_previous_email_does_not_verify_another_one(): void
    {
        Notification::fake();
        $client = $this->makeClient('cliente@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/auth/email/code')->assertOk();
        $code = $this->sentCode($client);

        // El correo cambia por fuera del perfil (por ejemplo, lo corrige un administrador) con un codigo en camino.
        $client->forceFill(['correo' => 'otro@example.com'])->save();

        $this->postJson('/api/auth/email/verify', ['codigo' => $code])
            ->assertStatus(422)
            ->assertJsonPath('message', EmailVerificationService::OTHER_EMAIL_MESSAGE);

        $this->assertFalse($client->fresh()->hasVerifiedEmail());
        $this->assertDatabaseMissing('codigos_verificacion_correo', ['usuario_id' => $client->id]);
    }

    public function test_an_administrator_changing_a_client_email_leaves_it_unverified(): void
    {
        Notification::fake();
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
        $client = $this->verified($this->makeClient('cliente@example.com'));

        Sanctum::actingAs($general);

        // Cambiarle el nombre no la toca; cambiarle el correo, si.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Cliente Corregido'])->assertOk()->assertJsonPath('data.correo_verificado', true);
        $this->putJson("/api/users/{$client->id}", ['correo' => 'corregido@example.com'])->assertOk()->assertJsonPath('data.correo_verificado', false);

        $this->assertFalse($client->fresh()->hasVerifiedEmail());
        // El administrador no dispara el codigo: el cliente lo pide desde la app. Solo sale el aviso de seguridad,
        // a la direccion anterior (SecurityNoticeService).
        Notification::assertNotSentTo($client->fresh(), EmailVerificationCodeNotification::class);
        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChangedNotification::class,
            fn ($notice, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'cliente@example.com',
        );
        Notification::assertSentTimes(EmailChangedNotification::class, 1);
    }

    public function test_verification_is_only_for_client_accounts(): void
    {
        Notification::fake();
        $business = Business::query()->create(['nombre' => 'Negocio A', 'estado' => true, 'fecha_registro' => now()]);
        $general = $this->makeUser($this->adminGeneralRole, 'general@example.com');

        // Sin sesion no hay nada que verificar.
        $this->postJson('/api/auth/email/code')->assertStatus(401);
        $this->postJson('/api/auth/email/verify', ['codigo' => '123456'])->assertStatus(401);

        Sanctum::actingAs($general);
        $this->postJson('/api/auth/email/code')->assertStatus(403);
        $this->postJson('/api/auth/email/verify', ['codigo' => '123456'])->assertStatus(403);

        // Las cuentas del panel nacen verificadas: las crea el administrador general.
        $this->postJson('/api/admin/administrators', [
            'nombre' => 'Admin Negocio',
            'correo' => 'admin.negocio@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'rol' => 'ADMINISTRADOR_NEGOCIO',
            'negocio_id' => $business->id,
        ])->assertCreated()->assertJsonPath('data.correo_verificado', true);

        $this->assertTrue(User::query()->where('correo', 'admin.negocio@example.com')->firstOrFail()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_codes_and_attempts_are_rate_limited(): void
    {
        Notification::fake();
        $client = $this->makeClient('cliente@example.com');
        Sanctum::actingAs($client);

        $this->postJson('/api/auth/email/code')->assertOk();

        // 10 intentos por minuto como maximo (cada codigo, ademas, solo aguanta 5).
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/auth/email/verify', ['codigo' => 'abc'])->assertStatus(422);
        }
        $this->postJson('/api/auth/email/verify', ['codigo' => 'abc'])
            ->assertStatus(429)
            ->assertJsonPath('success', false);

        // 10 codigos por hora como maximo, aunque se respete la espera entre uno y otro.
        for ($sent = 2; $sent <= 10; $sent++) {
            $this->travel(EmailVerificationService::RESEND_SECONDS + 1)->seconds();
            $this->postJson('/api/auth/email/code')->assertOk();
        }
        $this->travel(EmailVerificationService::RESEND_SECONDS + 1)->seconds();
        $this->postJson('/api/auth/email/code')->assertStatus(429);
        Notification::assertCount(10);
    }

    /**
     * El codigo del ultimo correo de verificacion enviado a la cuenta.
     */
    private function sentCode(User $user): string
    {
        $notifications = Notification::sent($user, EmailVerificationCodeNotification::class);
        $this->assertNotEmpty($notifications, 'No se envió ningún código a la cuenta.');

        return $notifications->last()->code;
    }

    /**
     * @return array<string, mixed>
     */
    private function registration(string $email): array
    {
        return $this->withCaptcha([
            'nombre' => 'Cuenta Nueva',
            'correo' => $email,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'acepta_terminos' => true,
            'terminos_version' => '2026-12-02',
        ]);
    }

    // Cliente recien creado: como al registrarse, todavia sin verificar.
    private function makeClient(string $email): User
    {
        return $this->makeUser($this->clienteRole, $email);
    }

    private function makeUser(Role $role, string $email, ?int $businessId = null): User
    {
        return User::query()->create([
            'nombre' => 'Usuario '.$email,
            'correo' => $email,
            'password' => 'Password123!',
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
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
