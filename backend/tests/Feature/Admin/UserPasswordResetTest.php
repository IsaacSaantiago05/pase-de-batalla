<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\UserController;
use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * La contrasena de una cuenta por PUT /api/users/{user}. Solo la restablece el administrador general: con la regla
 * de contrasenas del proyecto y cerrando las sesiones abiertas de esa cuenta. La suya no (va por el perfil, que pide
 * la actual), y un administrador de negocio no cambia la de nadie.
 */
class UserPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password123!';
    private const NEW_PASSWORD = 'ClaveNueva456!';

    private Role $clienteRole;
    private Role $adminNegocioRole;
    private Role $adminGeneralRole;
    private Business $business;
    private User $businessAdmin;
    private User $general;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clienteRole = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->adminNegocioRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_NEGOCIO', 'estado' => true]);
        $this->adminGeneralRole = Role::query()->create(['nombre' => 'ADMINISTRADOR_GENERAL', 'estado' => true]);

        $this->business = Business::query()->create(['nombre' => 'Negocio', 'estado' => true, 'fecha_registro' => now()]);

        $this->businessAdmin = $this->makeUser($this->adminNegocioRole, 'negocio@example.com', $this->business->id);
        $this->general = $this->makeUser($this->adminGeneralRole, 'general@example.com');
    }

    public function test_general_admin_resetting_a_client_password_closes_the_sessions_of_that_account(): void
    {
        $client = $this->verified($this->makeUser($this->clienteRole, 'cliente@example.com'));
        $clientToken = $client->createToken('cliente')->plainTextToken;
        $client->createToken('cliente');
        $generalToken = $this->general->createToken('panel')->plainTextToken;

        $this->withFreshToken($generalToken)->putJson("/api/users/{$client->id}", $this->newPassword())
            ->assertOk()
            ->assertJsonPath('data.correo', 'cliente@example.com')
            ->assertJsonPath('data.correo_verificado', true);

        // Se cierran todas las sesiones de esa cuenta; la del administrador general sigue abierta.
        $this->assertSame(0, $client->tokens()->count());
        $this->withFreshToken($clientToken)->getJson('/api/auth/me')->assertStatus(401);
        $this->withFreshToken($generalToken)->getJson('/api/auth/me')->assertOk();

        // La contrasena anterior deja de servir; entra con la nueva, y su correo sigue verificado.
        $this->login('cliente@example.com', self::PASSWORD)->assertStatus(422)->assertJsonPath('errors.correo.0', 'Credenciales inválidas.');
        $this->login('cliente@example.com', self::NEW_PASSWORD)->assertOk()->assertJsonPath('data.user.correo_verificado', true);
    }

    public function test_general_admin_resetting_an_administrator_password_also_closes_its_sessions(): void
    {
        $this->businessAdmin->createToken('panel');

        Sanctum::actingAs($this->general);

        $this->putJson("/api/users/{$this->businessAdmin->id}", $this->newPassword())->assertOk();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->businessAdmin->fresh()->password));
        $this->assertSame(0, $this->businessAdmin->tokens()->count());
    }

    public function test_general_admin_must_follow_the_password_rule_and_nothing_changes(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $client->createToken('cliente');
        $url = "/api/users/{$client->id}";

        Sanctum::actingAs($this->general);

        // Misma regla que el resto del proyecto: 8 caracteres, mayuscula y minuscula, numero y simbolo.
        $rejected = [
            'Ab1!' => 'La contraseña debe tener al menos 8 caracteres.',
            'clavenueva456!' => 'La contraseña debe tener al menos una letra mayúscula y una minúscula.',
            'ClaveNueva!!' => 'La contraseña debe tener al menos un número.',
            'ClaveNueva456' => 'La contraseña debe tener al menos un símbolo (por ejemplo ! @ # $).',
        ];

        foreach ($rejected as $password => $message) {
            $this->putJson($url, ['password' => $password, 'password_confirmation' => $password])
                ->assertStatus(422)
                ->assertJsonPath('errors.password.0', $message);
        }

        // La confirmacion es obligatoria y tiene que coincidir.
        foreach ([['password' => self::NEW_PASSWORD], ['password' => self::NEW_PASSWORD, 'password_confirmation' => 'Distinta789!']] as $payload) {
            $this->putJson($url, $payload)
                ->assertStatus(422)
                ->assertJsonPath('errors.password.0', 'La confirmación de la contraseña no coincide.');
        }

        // Una contrasena rechazada no se aplica aunque venga con otro dato valido.
        $this->putJson($url, ['nombre' => 'Otro Nombre', 'password' => 'corta', 'password_confirmation' => 'corta'])->assertStatus(422);

        $client->refresh();
        $this->assertTrue(Hash::check(self::PASSWORD, $client->password));
        $this->assertSame('Usuario cliente@example.com', $client->nombre);
        $this->assertSame(1, $client->tokens()->count());
    }

    public function test_general_admin_cannot_set_its_own_password_from_this_route(): void
    {
        $this->general->createToken('panel');

        Sanctum::actingAs($this->general);

        // Aqui no se pide la contrasena actual: con un token robado bastaria para quedarse con la cuenta.
        $this->putJson("/api/users/{$this->general->id}", $this->newPassword())
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', UserController::OWN_PASSWORD_MESSAGE);

        // Tampoco junto con otro dato: no se aplica nada de la peticion.
        $this->putJson("/api/users/{$this->general->id}", ['nombre' => 'Otro Nombre', ...$this->newPassword()])
            ->assertStatus(422)
            ->assertJsonPath('message', UserController::OWN_PASSWORD_MESSAGE);

        $this->general->refresh();
        $this->assertTrue(Hash::check(self::PASSWORD, $this->general->password));
        $this->assertSame('Usuario general@example.com', $this->general->nombre);
        $this->assertSame(1, $this->general->tokens()->count());

        // Por el perfil si, indicando la actual.
        $this->putJson('/api/profile', [...$this->newPassword(), 'password_actual' => self::PASSWORD])->assertOk();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->general->fresh()->password));
    }

    public function test_an_empty_password_is_not_a_reset(): void
    {
        $client = $this->makeUser($this->clienteRole, 'cliente@example.com');
        $client->createToken('cliente');

        Sanctum::actingAs($this->general);

        // Un formulario que manda el campo vacio al editar otros datos no cambia la contrasena ni cierra sesiones.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Nombre Corregido', 'password' => ''])->assertOk();
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Nombre Corregido', 'password' => null])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Nombre Corregido');

        $this->assertTrue(Hash::check(self::PASSWORD, $client->fresh()->password));
        $this->assertSame(1, $client->tokens()->count());

        // Y en su propia cuenta tampoco cuenta como querer cambiarla.
        $this->putJson("/api/users/{$this->general->id}", ['nombre' => 'General Corregido', 'password' => ''])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'General Corregido');
    }

    public function test_business_admin_cannot_set_a_client_password_whatever_it_sends(): void
    {
        $client = $this->makeClientOf($this->business, 'cliente@example.com');
        $client->createToken('cliente');

        Sanctum::actingAs($this->businessAdmin);

        $strong = $this->putJson("/api/users/{$client->id}", $this->newPassword())
            ->assertStatus(403)
            ->assertJsonPath('message', UserController::BUSINESS_ADMIN_RESTRICTED_MESSAGE);

        // No se le revisa la contrasena que manda: no puede cambiarla, y la respuesta es siempre la misma.
        $weak = $this->putJson("/api/users/{$client->id}", ['password' => 'corta'])->assertStatus(403);
        $this->assertSame($strong->json(), $weak->json());

        // Tampoco junto con un campo que si puede cambiar.
        $this->putJson("/api/users/{$client->id}", ['nombre' => 'Otro Nombre', ...$this->newPassword()])->assertStatus(403);

        $client->refresh();
        $this->assertTrue(Hash::check(self::PASSWORD, $client->password));
        $this->assertSame('Usuario cliente@example.com', $client->nombre);
        $this->assertSame(1, $client->tokens()->count());
    }

    /**
     * @return array{password: string, password_confirmation: string}
     */
    private function newPassword(): array
    {
        return ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];
    }

    private function login(string $email, string $password): TestResponse
    {
        $this->resetAuth();

        return $this->postJson('/api/auth/login', ['correo' => $email, 'password' => $password, 'app' => 'cliente']);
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
