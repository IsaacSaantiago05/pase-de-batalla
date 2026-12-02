<?php

namespace Tests;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Deja el correo de la cuenta como verificado, como si su dueño ya hubiera escrito el codigo que le llego.
     * Las cuentas de cliente lo necesitan para canjear recompensas.
     */
    protected function verified(User $user): User
    {
        $user->markEmailAsVerified();

        return $user;
    }

    /**
     * Inicia sesion en el panel como lo hace la app. Un administrador de negocio entra con la contraseña; el
     * administrador general escribe ademas el codigo de su app de autenticacion y, si aun no configura la verificacion
     * en dos pasos, la configura (como la primera vez que entra). Devuelve el token de la sesion completa y deja las
     * peticiones siguientes sin token.
     */
    protected function panelToken(User $user, string $password): string
    {
        $this->forgetAuthentication();
        $login = $this->postJson('/api/auth/login', ['correo' => $user->correo, 'password' => $password, 'app' => 'panel'])->assertOk();
        $this->forgetAuthentication();

        if ($login->json('data.dos_factores') === null && $login->json('data.user.dos_factores_activo') === null) {
            $token = $login->json('data.token');
        } elseif ($login->json('data.dos_factores') !== null) {
            $token = $this->postJson('/api/auth/two-factor/login', [
                'desafio' => $login->json('data.dos_factores.desafio'),
                'codigo' => $this->currentTotpCode($user),
            ])->assertOk()->json('data.token');
        } else {
            $setupToken = $login->json('data.token');
            $this->withToken($setupToken)->postJson('/api/auth/two-factor/setup')->assertOk();
            $this->forgetAuthentication();
            $token = $this->withToken($setupToken)
                ->postJson('/api/auth/two-factor/confirm', ['codigo' => $this->currentTotpCode($user)])
                ->assertOk()
                ->json('data.token');
        }

        $this->forgetAuthentication();

        return $token;
    }

    /**
     * El codigo que mostraria ahora la app de autenticacion de la cuenta. Si el de este momento ya se uso, se espera
     * al siguiente (cada codigo sirve una sola vez).
     */
    protected function currentTotpCode(User $user): string
    {
        $user->refresh();

        if ($user->dos_factores_ultimo_paso !== null && $user->dos_factores_ultimo_paso >= Totp::step(now()->getTimestamp())) {
            $this->travel(Totp::PERIOD)->seconds();
        }

        return Totp::codeAt($user->dos_factores_secreto, Totp::step(now()->getTimestamp()));
    }

    /**
     * En una prueba la aplicacion recuerda al ultimo usuario entre peticiones: esto lo olvida (y el token puesto),
     * para que la siguiente peticion se identifique solo con lo que lleve.
     */
    protected function forgetAuthentication(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->withoutToken();
    }

    /**
     * Agrega al cuerpo de la peticion un captcha resuelto, como lo hace la app antes de registrarse o de pedir
     * recuperar la contraseña. En las pruebas el reto es corto (CAPTCHA_MAX_NUMBER en phpunit.xml).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function withCaptcha(array $payload): array
    {
        return [...$payload, 'captcha' => $this->solvedCaptcha()];
    }

    /**
     * @return array{sal: string, numero: int, reto: string, firma: string}
     */
    protected function solvedCaptcha(): array
    {
        $challenge = $this->getJson('/api/auth/captcha')->assertOk()->json('data');

        for ($number = 0; $number <= $challenge['maximo']; $number++) {
            if (hash('sha256', $challenge['sal'].$number) === $challenge['reto']) {
                return ['sal' => $challenge['sal'], 'numero' => $number, 'reto' => $challenge['reto'], 'firma' => $challenge['firma']];
            }
        }

        $this->fail('No se encontro la respuesta del reto del captcha.');
    }
}
