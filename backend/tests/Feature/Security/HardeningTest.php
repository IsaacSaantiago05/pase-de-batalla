<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Role;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Protecciones del servidor que no son de una pantalla en particular: cabeceras de seguridad, que paginas pueden
 * llamar a la API (CORS), hosts y proxies de confianza, y los limites generales de intentos.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // Symfony guarda los hosts y proxies de confianza en la clase, no en la peticion: se limpian para que
        // no pasen a las demas pruebas.
        Request::setTrustedHosts([]);
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);

        parent::tearDown();
    }

    public function test_every_response_carries_the_security_headers(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Content-Security-Policy', SecurityHeaders::API_CONTENT_POLICY)
            ->assertHeaderMissing('X-Powered-By');

        // Tambien las respuestas de error de validacion y las que no son de la API.
        $this->postJson('/api/auth/login', [])->assertStatus(422)->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/up')->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_strict_transport_security_is_sent_only_over_https(): void
    {
        $this->getJson('http://localhost/api/auth/me')->assertHeaderMissing('Strict-Transport-Security');
        $this->getJson('https://localhost/api/auth/me')->assertHeader('Strict-Transport-Security', SecurityHeaders::STRICT_TRANSPORT);
    }

    public function test_outside_local_only_the_two_apps_are_allowed_origins(): void
    {
        $production = $this->corsConfig([
            'APP_ENV' => 'production',
            'FRONTEND_USER_URL' => 'https://app.example.test/alguna/ruta',
            'FRONTEND_ADMIN_URL' => 'https://Panel.Example.Test:8443/',
            'CORS_ALLOWED_ORIGINS' => ' https://otra.example.test , no-es-una-direccion,',
        ]);

        $this->assertSame(
            ['https://app.example.test', 'https://panel.example.test:8443', 'https://otra.example.test'],
            $production['allowed_origins'],
        );
        $this->assertSame([], $production['allowed_origins_patterns']);
        $this->assertFalse($production['supports_credentials']);

        // En el entorno local se acepta cualquier origen, para probar desde otro puerto o desde un celular.
        $this->assertSame(['*'], $this->corsConfig(['APP_ENV' => 'local'])['allowed_origins']);
    }

    public function test_a_page_from_another_site_cannot_read_the_api(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.test', 'https://panel.example.test']]);

        $this->getJson('/api/auth/me', ['Origin' => 'https://app.example.test'])
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.test');

        $this->getJson('/api/auth/me', ['Origin' => 'https://sitio-ajeno.example'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');

        // La consulta previa del navegador (OPTIONS) tampoco le da permiso.
        $this->call('OPTIONS', '/api/auth/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://sitio-ajeno.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');

        $this->call('OPTIONS', '/api/auth/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://panel.example.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://panel.example.test');
    }

    public function test_outside_local_the_server_builds_addresses_only_for_its_own_host(): void
    {
        Route::get('/_prueba/direccion', fn () => response()->json(['url' => url('api/media/negocios/foto.jpg')]));

        // En pruebas y en local no se revisa el host: se simula el entorno de produccion.
        $this->app['env'] = 'production';
        config(['app.url' => 'https://api.example.test', 'app.trusted_hosts' => ['api2.example.test']]);

        $this->getJson('https://api.example.test/_prueba/direccion')
            ->assertOk()
            ->assertJsonPath('url', 'https://api.example.test/api/media/negocios/foto.jpg');
        $this->getJson('https://api2.example.test/_prueba/direccion')->assertOk();

        // Con otro encabezado Host (o un subdominio que nadie autorizo) no se arma ninguna direccion.
        $this->getJson('https://sitio-ajeno.example/_prueba/direccion')->assertStatus(400);
        $this->getJson('https://otro.api.example.test/_prueba/direccion')->assertStatus(400);
    }

    public function test_the_visitor_address_comes_from_the_proxy_only_when_the_proxy_is_trusted(): void
    {
        Route::get('/_prueba/visitante', fn (Request $request) => response()->json([
            'ip' => $request->ip(),
            'https' => $request->isSecure(),
        ]));

        $forwarded = ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'];

        // Sin proxy configurado, lo que diga la peticion sobre "quien la reenvio" se ignora: cualquiera podria inventarlo.
        $this->getJson('/_prueba/visitante', $forwarded)
            ->assertJsonPath('ip', '127.0.0.1')
            ->assertJsonPath('https', false);

        config(['trustedproxy.proxies' => '*']);

        $this->getJson('/_prueba/visitante', $forwarded)
            ->assertJsonPath('ip', '203.0.113.7')
            ->assertJsonPath('https', true);
    }

    public function test_login_is_also_limited_by_ip_across_different_emails(): void
    {
        for ($attempt = 1; $attempt <= AppServiceProvider::LOGIN_ATTEMPTS_PER_IP; $attempt++) {
            $this->postJson('/api/auth/login', [
                'correo' => "cuenta{$attempt}@example.com",
                'password' => 'Password123!',
                'app' => 'cliente',
            ])->assertStatus(422);
        }

        // Un correo que todavia no se habia probado ya no pasa: el tope es de la IP.
        $this->postJson('/api/auth/login', [
            'correo' => 'otra.cuenta@example.com',
            'password' => 'Password123!',
            'app' => 'cliente',
        ])->assertStatus(429)->assertJsonPath('success', false);
    }

    public function test_the_api_has_a_general_limit_per_account(): void
    {
        $role = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $create = fn (string $correo): User => User::query()->create([
            'nombre' => 'Cliente',
            'correo' => $correo,
            'password' => 'Password123!',
            'rol_id' => $role->id,
            'estado' => true,
            'fecha_registro' => now(),
        ]);

        Sanctum::actingAs($create('insistente@example.com'));

        for ($request = 1; $request <= AppServiceProvider::API_REQUESTS_PER_MINUTE; $request++) {
            $this->getJson('/api/points/balance')->assertOk();
        }

        $this->getJson('/api/points/balance')->assertStatus(429);

        // El tope es por cuenta: otra persona desde la misma red sigue entrando.
        Sanctum::actingAs($create('tranquila@example.com'));
        $this->getJson('/api/points/balance')->assertOk();
    }

    /**
     * Lee config/cors.php como lo haria el servidor con esas variables de entorno.
     *
     * @param  array<string, string>  $environment
     * @return array<string, mixed>
     */
    private function corsConfig(array $environment): array
    {
        // env() busca primero en $_SERVER: basta ponerlas ahi mientras se lee el archivo.
        $previous = [];

        foreach ($environment as $name => $value) {
            $previous[$name] = $_SERVER[$name] ?? null;
            $_SERVER[$name] = $value;
        }

        try {
            return require config_path('cors.php');
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === null) {
                    unset($_SERVER[$name]);
                } else {
                    $_SERVER[$name] = $value;
                }
            }
        }
    }
}
