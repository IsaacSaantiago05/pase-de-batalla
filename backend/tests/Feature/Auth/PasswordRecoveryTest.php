<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\AuthController;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * "Olvide mi contrasena" y "Nueva contrasena": mensajes en español, sin revelar que correos tienen cuenta, y al
 * restablecer se cierran todas las sesiones abiertas.
 */
class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const BAD_LINK = 'El enlace para restablecer la contraseña no es válido o ya venció. Pide uno nuevo.';

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->ana = User::query()->create([
            'nombre' => 'Ana Cliente',
            'correo' => 'ana@example.com',
            'password' => 'Password123!',
            'rol_id' => $role->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    public function test_forgot_password_answers_the_same_whether_the_email_has_an_account_or_not(): void
    {
        Notification::fake();

        $registered = $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'ana@example.com']))->assertOk();
        $unknown = $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'nadie@example.com']))->assertOk();
        // Otra vez antes de un minuto: Laravel no manda otro correo, pero la respuesta no cambia.
        $again = $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'ana@example.com']))->assertOk();

        $this->assertSame(AuthController::RESET_LINK_MESSAGE, $registered->json('message'));
        $this->assertSame($registered->json(), $unknown->json());
        $this->assertSame($registered->json(), $again->json());

        // Solo la cuenta registrada recibe el correo, una vez y en español.
        Notification::assertSentToTimes($this->ana, ResetPasswordNotification::class, 1);
        Notification::assertSentTo($this->ana, ResetPasswordNotification::class, fn ($notification) => $notification->locale === 'es');
        Notification::assertCount(1);
    }

    public function test_the_reset_email_is_actually_sent_to_the_account_email(): void
    {
        // Sin Notification::fake: el correo pasa por el mailer de pruebas ("array"), como pasaria por el real.
        // Antes la notificacion se daba por enviada sin mandarse, porque Laravel buscaba la direccion en `email`.
        $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'ana@example.com']))->assertOk();

        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        $recipients = $messages[0]->getEnvelope()->getRecipients();
        $this->assertCount(1, $recipients);
        $this->assertSame('ana@example.com', $recipients[0]->getAddress());
        $this->assertSame('Restablece tu contraseña de Pase de Batalla', $messages[0]->getOriginalMessage()->getSubject());
        $this->assertStringContainsString('Todos los derechos reservados.', $messages[0]->getOriginalMessage()->getHtmlBody());
    }

    public function test_the_reset_email_is_in_spanish(): void
    {
        config(['app.frontend_user_url' => 'https://app.example.test/']);

        $mail = (new ResetPasswordNotification('token-de-prueba'))->toMail($this->ana);

        $this->assertSame('Restablece tu contraseña de Pase de Batalla', $mail->subject);
        $this->assertSame('¡Hola, Ana Cliente!', $mail->greeting);
        $this->assertSame('Restablecer contraseña', $mail->actionText);
        // El enlace lleva directo a la pantalla "Nueva contraseña" de la app del cliente.
        $this->assertSame('https://app.example.test/reset-password?token=token-de-prueba&correo=ana%40example.com', $mail->actionUrl);
        $this->assertContains('El enlace vence en 60 minutos y solo se puede usar una vez.', $mail->outroLines);

        // Los textos fijos de la plantilla de Laravel salen en español (lang/es.json).
        $this->app->setLocale('es');
        $html = (string) $mail->render();

        $this->assertStringContainsString('Si el botón', $html);
        $this->assertStringContainsString('Todos los derechos reservados.', $html);
        $this->assertStringNotContainsString('trouble clicking', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringNotContainsString('Regards', $html);
    }

    public function test_the_reset_link_never_follows_the_host_of_the_request(): void
    {
        // Quien pide el correo de otra cuenta puede mandar el encabezado Host que quiera: el enlace no lo usa.
        config(['app.frontend_user_url' => 'https://app.example.test']);
        Notification::fake();

        $this->postJson('http://sitio-ajeno.example/api/auth/forgot-password', $this->withCaptcha(['correo' => 'ana@example.com']))->assertOk();

        Notification::assertSentTo($this->ana, ResetPasswordNotification::class, function (ResetPasswordNotification $notification): bool {
            $url = $notification->toMail($this->ana)->actionUrl;

            return str_starts_with($url, 'https://app.example.test/reset-password?token=') && ! str_contains($url, 'sitio-ajeno');
        });
    }

    public function test_links_from_older_emails_still_lead_to_the_app(): void
    {
        config(['app.frontend_user_url' => 'https://app.example.test']);

        $this->get('/reset-password/token-viejo?email=ana%40example.com')
            ->assertRedirect('https://app.example.test/reset-password?token=token-viejo&correo=ana%40example.com');
    }

    public function test_resetting_the_password_closes_every_open_session(): void
    {
        $phone = $this->ana->createToken('cliente')->plainTextToken;
        $this->ana->createToken('cliente');

        $this->postJson('/api/auth/reset-password', [
            'token' => Password::broker()->createToken($this->ana),
            'correo' => 'ana@example.com',
            'password' => 'ClaveNueva456!',
            'password_confirmation' => 'ClaveNueva456!',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Contraseña restablecida. Ya puedes iniciar sesión con tu nueva contraseña.');

        $this->assertSame(0, $this->ana->tokens()->count());
        $this->assertTrue(Hash::check('ClaveNueva456!', $this->ana->fresh()->password));

        // La sesion que estaba abierta ya no sirve.
        $this->app['auth']->forgetGuards();
        $this->withToken($phone)->getJson('/api/auth/me')->assertStatus(401);

        // Se entra con la contrasena nueva.
        $this->app['auth']->forgetGuards();
        $this->withoutToken()
            ->postJson('/api/auth/login', ['correo' => 'ana@example.com', 'password' => 'ClaveNueva456!', 'app' => 'cliente'])
            ->assertOk();
    }

    public function test_an_invalid_or_incomplete_link_is_explained_in_spanish(): void
    {
        $session = $this->ana->createToken('cliente');

        // Token que no es el del correo (o que ya se uso o vencio).
        $this->postJson('/api/auth/reset-password', [
            'token' => 'token-falso',
            'correo' => 'ana@example.com',
            'password' => 'ClaveNueva456!',
            'password_confirmation' => 'ClaveNueva456!',
        ])->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);

        // Un correo sin cuenta responde lo mismo.
        $this->postJson('/api/auth/reset-password', [
            'token' => 'token-falso',
            'correo' => 'nadie@example.com',
            'password' => 'ClaveNueva456!',
            'password_confirmation' => 'ClaveNueva456!',
        ])->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);

        // Enlace incompleto: sin token.
        $this->postJson('/api/auth/reset-password', [
            'correo' => 'ana@example.com',
            'password' => 'ClaveNueva456!',
            'password_confirmation' => 'ClaveNueva456!',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.token.0', 'El enlace para restablecer la contraseña no está completo. Pide uno nuevo.');

        // Nada cambio: misma contrasena y la sesion sigue abierta.
        $this->assertTrue(Hash::check('Password123!', $this->ana->fresh()->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $session->accessToken->id]);
    }

    public function test_validation_messages_are_in_spanish_and_only_name_the_first_error(): void
    {
        $response = $this->postJson('/api/auth/login', [])->assertStatus(422);

        // Antes salia "Escribe tu correo. (and 2 more errors)".
        $response->assertJsonPath('message', 'Escribe tu correo.');
        $response->assertJsonPath('errors.password.0', 'Escribe tu contraseña.');
        $response->assertJsonPath('errors.app.0', 'Falta indicar desde qué app se inicia sesión.');

        $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'no-es-correo']))
            ->assertStatus(422)
            ->assertJsonPath('message', 'El correo no es válido.');

        $this->postJson('/api/auth/reset-password', [
            'token' => 'x',
            'correo' => 'ana@example.com',
            'password' => 'corta',
            'password_confirmation' => 'corta',
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La contraseña debe tener al menos 8 caracteres.');
    }

    public function test_a_mail_server_failure_is_reported_and_does_not_block_asking_again(): void
    {
        Exceptions::fake();
        $this->useBrokenMailServer();

        // No es un error 500 ni la promesa de un correo que no va a llegar.
        $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'ana@example.com']))
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', AuthController::MAIL_FAILED_MESSAGE);

        // El motivo queda en el log y el enlace que no salio no deja bloqueado el siguiente intento.
        Exceptions::assertReported(TransportException::class);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ana@example.com']);

        // Un correo sin cuenta no intenta enviar nada: responde como siempre.
        $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'nadie@example.com']))
            ->assertOk()
            ->assertJsonPath('message', AuthController::RESET_LINK_MESSAGE);

        // Con el servidor de correo de vuelta, se puede pedir otra vez sin esperar el minuto entre enlaces.
        config(['mail.default' => 'array']);
        $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'ana@example.com']))->assertOk();

        $this->assertCount(1, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'ana@example.com']);
    }

    public function test_the_mail_test_command_says_whether_mail_is_really_sent(): void
    {
        // Con "log" (desarrollo) o "array" (pruebas) no se envia nada: lo avisa en vez de decir que salio.
        config(['mail.default' => 'log']);
        $this->artisan('correo:probar', ['destino' => 'ana@example.com'])
            ->expectsOutputToContain('MAIL_MAILER=log: los correos no se envian.')
            ->assertExitCode(1);

        // Con un servidor de correo que falla muestra el motivo.
        $this->useBrokenMailServer();
        $this->artisan('correo:probar', ['destino' => 'ana@example.com'])
            ->expectsOutputToContain('No se pudo enviar: Servidor de correo de prueba caído.')
            ->assertExitCode(1);

        // Con uno que funciona, el correo sale hacia la direccion indicada.
        config(['mail.mailers.entrega' => ['transport' => 'array'], 'mail.default' => 'entrega']);
        $this->artisan('correo:probar', ['destino' => 'ana@example.com'])
            ->expectsOutputToContain('Correo de prueba enviado a ana@example.com')
            ->assertExitCode(0);

        $messages = app('mail.manager')->mailer('entrega')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame('ana@example.com', $messages[0]->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame('Prueba de correo de Pase de Batalla', $messages[0]->getOriginalMessage()->getSubject());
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
