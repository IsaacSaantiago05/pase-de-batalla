<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\UserController;
use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * El `estado` de una cuenta por PUT /api/users/{user} y PATCH /api/users/{user}/status. Una cuenta desactivada
 * pierde el acceso a toda la plataforma, no solo a un negocio: lo decide el administrador general, no un negocio.
 */
class UserStatusChangeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123!';
    private const ROLE_NOT_ALLOWED = 'No tienes permisos para realizar esta acción.';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;
    private Business $otherBusiness;
    private User $businessAdmin;
    private User $general;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->business = Business::query()->create(['nombre' => 'Negocio', 'estado' => true, 'fecha_registro' => now()]);
        $this->otherBusiness = Business::query()->create(['nombre' => 'Otro Negocio', 'estado' => true, 'fecha_registro' => now()]);

        $this->businessAdmin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
    }

    public function test_business_admin_cannot_deactivate_a_client_through_the_update_route(): void
    {
        $client = $this->makeClientOf($this->business, 'cliente@example.com');

        Sanctum::actingAs($this->businessAdmin);

        $this->putJson("/api/users/{$client->id}", ['estado' => false])
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', UserController::BUSINESS_ADMIN_RESTRICTED_MESSAGE);

        // Tampoco junto con el nombre, que si puede cambiar: no se aplica nada de la peticion.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Otro Nombre', 'estado' => false])
            ->assertStatus(403)
            ->assertJsonPath('message', UserController::BUSINESS_ADMIN_RESTRICTED_MESSAGE);

        // Basta con que el campo venga, aunque sea el valor que la cuenta ya tiene: igual que los otros restringidos.
        $this->putJson("/api/users/{$client->id}", ['estado' => true])->assertStatus(403);

        $client->refresh();
        $this->assertTrue($client->isActive());
        $this->assertSame('Usuario cliente@example.com', $client->nombre);

        // El nombre de su cliente si lo puede corregir.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Nombre Corregido'])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Nombre Corregido')
            ->assertJsonPath('data.estado', true);

        // El cliente sigue entrando a la app.
        $this->login('cliente@example.com')->assertOk();
    }

    public function test_business_admin_cannot_use_the_status_route(): void
    {
        $client = $this->makeClientOf($this->business, 'cliente@example.com');
        // Cliente asignado al negocio (como se guardaban antes), sin movimientos.
        $assigned = $this->makeUser($this->clienteRole, 'asignado@example.com', $this->business->id);
        $otherClient = $this->makeClientOf($this->otherBusiness, 'cliente.otro@example.com');

        Sanctum::actingAs($this->businessAdmin);

        // Ni a sus clientes ni a nadie: la ruta es solo del administrador general.
        foreach ([$client, $assigned, $otherClient, $this->general, $this->businessAdmin] as $target) {
            foreach ([false, true] as $status) {
                $this->patchJson("/api/users/{$target->id}/status", ['estado' => $status])
                    ->assertStatus(403)
                    ->assertJsonPath('message', self::ROLE_NOT_ALLOWED);
            }

            $this->assertTrue($target->fresh()->isActive());
        }
    }

    public function test_business_admin_cannot_reactivate_a_client_the_general_admin_deactivated(): void
    {
        $client = $this->makeClientOf($this->business, 'cliente@example.com');
        $client->update(['estado' => false]);

        Sanctum::actingAs($this->businessAdmin);

        $this->putJson("/api/users/{$client->id}", ['estado' => true])->assertStatus(403);
        $this->patchJson("/api/users/{$client->id}/status", ['estado' => true])->assertStatus(403);

        $this->assertFalse($client->fresh()->isActive());
    }

    public function test_general_admin_still_deactivates_and_reactivates_an_account(): void
    {
        $client = $this->makeClientOf($this->business, 'cliente@example.com');

        Sanctum::actingAs($this->general);

        $this->patchJson("/api/users/{$client->id}/status", ['estado' => false])
            ->assertOk()
            ->assertJsonPath('data.estado', false);
        $this->assertFalse($client->fresh()->isActive());

        // Desactivada no entra a la app, en ningun negocio.
        $this->login('cliente@example.com')->assertStatus(422)->assertJsonPath('errors.correo.0', 'Usuario inactivo.');

        // Tambien por la ruta de edicion.
        Sanctum::actingAs($this->general);
        $this->putJson("/api/users/{$client->id}", ['estado' => true])
            ->assertOk()
            ->assertJsonPath('data.estado', true);
        $this->assertTrue($client->fresh()->isActive());

        $this->login('cliente@example.com')->assertOk();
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
}
