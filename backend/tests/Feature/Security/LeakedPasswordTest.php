<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Las contrasenas nuevas que aparecen en filtraciones conocidas se rechazan (Have I Been Pwned). A ese servicio
 * solo viajan los primeros 5 caracteres de la huella SHA-1, nunca la contrasena.
 */
class LeakedPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const LEAKED = 'Password123!';

    private const SAFE = 'Tortuga-Azul-Marea7';

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        // Las demas pruebas la tienen apagada (phpunit.xml); aqui se prende con el servicio simulado.
        config(['auth.check_leaked_passwords' => true]);

        $role = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->client = User::query()->create([
            'nombre' => 'Cliente',
            'correo' => 'cliente.filtrada@example.com',
            'password' => 'Original-Segura9!',
            'rol_id' => $role->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    public function test_a_leaked_password_is_rejected_with_a_spanish_message(): void
    {
        $this->fakeLeakedPasswords([self::LEAKED]);
        Sanctum::actingAs($this->client);

        $this->putJson('/api/profile', $this->passwordChange(self::LEAKED))
            ->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'Esta contraseña apareció en una filtración de datos de otro sitio. Elige una distinta.');

        // Solo viajo el prefijo de la huella, no la contrasena.
        $prefix = substr(strtoupper(sha1(self::LEAKED)), 0, 5);
        Http::assertSent(fn (HttpRequest $request) => $request->url() === "https://api.pwnedpasswords.com/range/{$prefix}");
        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url().$request->body(), self::LEAKED));
    }

    public function test_a_password_that_is_not_leaked_is_accepted(): void
    {
        $this->fakeLeakedPasswords([self::LEAKED]);
        Sanctum::actingAs($this->client);

        $this->putJson('/api/profile', $this->passwordChange(self::SAFE))->assertOk();
    }

    public function test_the_password_is_accepted_if_the_service_does_not_answer(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);
        Sanctum::actingAs($this->client);

        $this->putJson('/api/profile', $this->passwordChange(self::LEAKED))->assertOk();
    }

    public function test_the_check_can_be_turned_off(): void
    {
        config(['auth.check_leaked_passwords' => false]);
        Http::fake();
        Sanctum::actingAs($this->client);

        $this->putJson('/api/profile', $this->passwordChange(self::LEAKED))->assertOk();
        Http::assertNothingSent();
    }

    /**
     * @param  array<int, string>  $leaked
     */
    private function fakeLeakedPasswords(array $leaked): void
    {
        $lines = [];
        foreach ($leaked as $password) {
            $lines[] = substr(strtoupper(sha1($password)), 5).':12345';
        }

        Http::fake(['api.pwnedpasswords.com/*' => Http::response(implode("\r\n", $lines))]);
    }

    /**
     * @return array<string, string>
     */
    private function passwordChange(string $password): array
    {
        return [
            'password' => $password,
            'password_confirmation' => $password,
            'password_actual' => 'Original-Segura9!',
        ];
    }
}
