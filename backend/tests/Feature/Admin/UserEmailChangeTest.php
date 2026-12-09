<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\UserController;
use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Role;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\EmailVerificationCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * El correo de una cuenta por PUT /api/users/{user}. Quien controla el correo puede pedir "olvide mi contrasena"
 * y quedarse con la cuenta: un negocio no lo cambia, y el administrador general solo corrige el de un cliente
 * (el correo nuevo queda sin verificar y se cierran las sesiones abiertas de esa cuenta).
 */
class UserEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123!';
    private const NOT_MANAGEABLE = 'No tienes permiso para editar este usuario.';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $businessA;
    private Business $businessB;
    private User $adminA;
    private User $general;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->businessA = Business::query()->create(['nombre' => 'Negocio A', 'estado' => true, 'fecha_registro' => now()]);
        $this->businessB = Business::query()->create(['nombre' => 'Negocio B', 'estado' => true, 'fecha_registro' => now()]);

        $this->adminA = $this->makeUser($this->adminNegocioRole, 'negocio.a@example.com', $this->businessA->id);
        $this->general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
    }

    public function test_business_admin_cannot_change_the_email_of_a_client(): void
    {
        $client = $this->verified($this->makeClientOf($this->businessA, 'cliente@example.com'));
        $client->createToken('cliente');

        Sanctum::actingAs($this->adminA);

        $this->putJson("/api/users/{$client->id}", ['correo' => 'atacante@example.com'])
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', UserController::BUSINESS_ADMIN_RESTRICTED_MESSAGE);

        // Tampoco junto con un campo que si puede cambiar: no se aplica nada de la peticion.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Otro Nombre', 'correo' => 'atacante@example.com'])
            ->assertStatus(403)
            ->assertJsonPath('message', UserController::BUSINESS_ADMIN_RESTRICTED_MESSAGE);

        // Basta con que el campo venga, aunque sea el mismo correo: igual que rol, negocio y contrasena.
        $this->putJson("/api/users/{$client->id}", ['correo' => 'cliente@example.com'])->assertStatus(403);

        $client->refresh();
        $this->assertSame('cliente@example.com', $client->correo);
        $this->assertSame('Usuario cliente@example.com', $client->nombre);
        $this->assertTrue($client->hasVerifiedEmail());
        $this->assertSame(1, $client->tokens()->count());

        // El nombre de su cliente si lo puede corregir.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Nombre Corregido'])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Nombre Corregido')
            ->assertJsonPath('data.correo', 'cliente@example.com')
            ->assertJsonPath('data.correo_verificado', true);
    }

    public function test_business_admin_cannot_take_over_a_client_account_through_forgot_password(): void
    {
        Notification::fake();
        $client = $this->makeClientOf($this->businessA, 'cliente@example.com');
        // Cliente asignado al negocio (como se guardaban antes), sin movimientos: tambien lo "gestiona" el negocio.
        $assigned = $this->makeUser($this->clienteRole, 'asignado@example.com', $this->businessA->id);

        Sanctum::actingAs($this->adminA);

        foreach ([$client, $assigned] as $victim) {
            $this->putJson("/api/users/{$victim->id}", ['correo' => 'atacante@example.com'])->assertStatus(403);
        }

        // El correo del atacante sigue sin tener cuenta: pedir el enlace de recuperacion no le manda nada.
        $this->postJson('/api/auth/forgot-password', $this->withCaptcha(['correo' => 'atacante@example.com']))->assertOk();
        Notification::assertNothingSent();

        $this->assertDatabaseMissing('usuarios', ['correo' => 'atacante@example.com']);
        $this->assertSame('cliente@example.com', $client->fresh()->correo);
        $this->assertSame('asignado@example.com', $assigned->fresh()->correo);
    }

    public function test_business_admin_gets_the_same_answer_whether_the_email_is_taken_or_not(): void
    {
        $client = $this->makeClientOf($this->businessA, 'cliente@example.com');
        $this->makeUser($this->clienteRole, 'ocupado@example.com');

        Sanctum::actingAs($this->adminA);

        // Sin esto la respuesta (422 "ya existe" o 403) serviria para averiguar que correos tienen cuenta.
        $taken = $this->putJson("/api/users/{$client->id}", ['correo' => 'ocupado@example.com'])->assertStatus(403);
        $free = $this->putJson("/api/users/{$client->id}", ['correo' => 'libre@example.com'])->assertStatus(403);

        $this->assertSame($free->json(), $taken->json());
    }

    public function test_business_admin_cannot_edit_accounts_that_are_not_its_clients(): void
    {
        $otherClient = $this->makeClientOf($this->businessB, 'cliente.b@example.com');
        $noMovements = $this->makeUser($this->clienteRole, 'sin.movimientos@example.com');
        $otherAdmin = $this->makeUser($this->adminNegocioRole, 'negocio.b@example.com', $this->businessB->id);
        $colleague = $this->makeUser($this->adminNegocioRole, 'colega.a@example.com', $this->businessA->id);

        Sanctum::actingAs($this->adminA);

        // Ni clientes de otro negocio, ni otros administradores (tampoco de su negocio), ni su propia cuenta.
        foreach ([$otherClient, $noMovements, $otherAdmin, $colleague, $this->general, $this->adminA] as $target) {
            $email = $target->correo;

            foreach ([['correo' => 'atacante@example.com'], ['nombre' => 'Otro Nombre']] as $payload) {
                $this->putJson("/api/users/{$target->id}", $payload)
                    ->assertStatus(403)
                    ->assertJsonPath('message', self::NOT_MANAGEABLE);
            }

            $this->assertSame($email, $target->fresh()->correo);
        }
    }

    public function test_general_admin_changing_a_client_email_closes_its_sessions_and_leaves_it_unverified(): void
    {
        Notification::fake();
        $client = $this->verified($this->makeUser($this->clienteRole, 'cliente@example.com'));
        $clientToken = $client->createToken('cliente')->plainTextToken;
        $client->createToken('cliente');
        $generalToken = $this->general->createToken('panel')->plainTextToken;

        $this->withFreshToken($generalToken)->putJson("/api/users/{$client->id}", ['correo' => 'corregido@example.com'])
            ->assertOk()
            ->assertJsonPath('data.correo', 'corregido@example.com')
            ->assertJsonPath('data.correo_verificado', false);

        $client->refresh();
        $this->assertSame('corregido@example.com', $client->correo);
        $this->assertFalse($client->hasVerifiedEmail());

        // Se cierran todas las sesiones de esa cuenta; la del administrador general sigue abierta.
        $this->assertSame(0, $client->tokens()->count());
        $this->withFreshToken($clientToken)->getJson('/api/auth/me')->assertStatus(401);
        $this->withFreshToken($generalToken)->getJson('/api/auth/me')->assertOk();

        // Entra con el correo nuevo y su contrasena de siempre; con el correo anterior ya no.
        $this->login('cliente@example.com')->assertStatus(422)->assertJsonPath('errors.correo.0', 'Credenciales inválidas.');
        $this->login('corregido@example.com')->assertOk()->assertJsonPath('data.user.correo_verificado', false);

        // El administrador no dispara el codigo: el cliente lo pide desde la app. Solo sale el aviso de seguridad,
        // a la direccion anterior (SecurityNoticeService).
        Notification::assertNotSentTo($client, EmailVerificationCodeNotification::class);
        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChangedNotification::class,
            fn ($notice, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'cliente@example.com',
        );
        Notification::assertSentTimes(EmailChangedNotification::class, 1);
    }

    public function test_general_admin_editing_other_data_keeps_the_sessions_and_the_verification(): void
    {
        $client = $this->verified($this->makeUser($this->clienteRole, 'cliente@example.com'));
        $client->createToken('cliente');

        Sanctum::actingAs($this->general);

        // Cambiar otro dato, reenviar el mismo correo o cambiarle solo las mayusculas no es cambiar el correo.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Nombre Corregido'])->assertOk();
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Otro Nombre', 'correo' => 'cliente@example.com'])->assertOk();
        $this->putJson("/api/users/{$client->id}", ['correo' => 'Cliente@Example.com'])
            ->assertOk()
            ->assertJsonPath('data.correo_verificado', true);

        $this->assertTrue($client->fresh()->hasVerifiedEmail());
        $this->assertSame(1, $client->tokens()->count());
    }

    public function test_general_admin_gets_the_email_errors_in_spanish_and_nothing_changes(): void
    {
        $client = $this->verified($this->makeUser($this->clienteRole, 'cliente@example.com'));
        $client->createToken('cliente');
        $this->makeUser($this->clienteRole, 'ocupado@example.com');

        Sanctum::actingAs($this->general);

        $this->putJson("/api/users/{$client->id}", ['correo' => 'ocupado@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('errors.correo.0', 'Ya existe una cuenta con ese correo.');
        $this->putJson("/api/users/{$client->id}", ['correo' => 'no-es-un-correo'])
            ->assertStatus(422)
            ->assertJsonPath('errors.correo.0', 'El correo no es válido.');

        $client->refresh();
        $this->assertSame('cliente@example.com', $client->correo);
        $this->assertTrue($client->hasVerifiedEmail());
        $this->assertSame(1, $client->tokens()->count());
    }

    public function test_general_admin_cannot_change_an_administrator_email_from_this_route(): void
    {
        $otherGeneral = $this->makeUser($this->adminGeneralRole, 'general.dos@example.com');
        $this->adminA->createToken('panel');

        Sanctum::actingAs($this->general);

        // El correo de un administrador va por Administradores, que es la via documentada.
        foreach ([$this->adminA, $otherGeneral] as $administrator) {
            $this->putJson("/api/users/{$administrator->id}", ['correo' => 'otro@example.com'])
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', UserController::ADMINISTRATOR_EMAIL_MESSAGE);
        }

        // El propio tampoco: aqui no se pide la contrasena actual y un token robado bastaria.
        $this->putJson("/api/users/{$this->general->id}", ['correo' => 'otro@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('message', UserController::OWN_EMAIL_MESSAGE);

        $this->assertSame('negocio.a@example.com', $this->adminA->fresh()->correo);
        $this->assertSame('general.dos@example.com', $otherGeneral->fresh()->correo);
        $this->assertSame('general@example.com', $this->general->fresh()->correo);
        $this->assertDatabaseMissing('usuarios', ['correo' => 'otro@example.com']);
        $this->assertSame(1, $this->adminA->tokens()->count());

        // Reenviar el mismo correo junto con otro dato no es un cambio de correo.
        $this->putJson("/api/users/{$this->adminA->id}", ['nombre' => 'Nombre Corregido', 'correo' => 'negocio.a@example.com'])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Nombre Corregido');

        // Por Administradores si se cambia, y ahi se cierran las sesiones de esa cuenta.
        $this->putJson("/api/admin/administrators/{$this->adminA->id}", ['correo' => 'otro@example.com'])
            ->assertOk()
            ->assertJsonPath('data.correo', 'otro@example.com');
        $this->assertSame(0, $this->adminA->tokens()->count());
    }

    private function login(string $email): TestResponse
    {
        $this->resetAuth();

        return $this->postJson('/api/auth/login', ['correo' => $email, 'password' => self::PASSWORD, 'app' => 'cliente']);
    }

    private function makeUser(Role $role, string $email, ?int $businessId = null): User
    {
        return User::query()->create([
            'nombre' => 'Usuario '.$email,
            'correo' => $email,
            'password' => self::PASSWORD,
            'rol_id' => $role->id,
            'negocio_id' => $businessId,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    // Cliente de un negocio: no le pertenece, pero tiene movimientos de puntos en el.
    private function makeClientOf(Business $business, string $email): User
    {
        $client = $this->makeUser($this->clienteRole, $email);

        PointMovement::query()->create([
            'usuario_id' => $client->id,
            'negocio_id' => $business->id,
            'qr_id' => null,
            'cantidad' => 10,
            'tipo' => 'GANANCIA',
            'fecha' => now(),
        ]);

        return $client;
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
}
