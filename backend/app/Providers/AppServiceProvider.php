<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public const LOGIN_ATTEMPTS_PER_IP = 20;

    public const LOGIN_ATTEMPTS_PER_ACCOUNT_PER_HOUR = 10;

    public const API_REQUESTS_PER_MINUTE = 240;

    public const LEAKED_PASSWORD_TIMEOUT_SECONDS = 5;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Revision de contrasenas filtradas (Have I Been Pwned): Laravel espera hasta 30 segundos a que responda.
        // Si no contesta en 5, la contrasena se acepta (solo se revisan sus reglas): registrarse no depende de un
        // servicio externo.
        $this->app->singleton(UncompromisedVerifier::class, fn ($app) => new NotPwnedVerifier($app[HttpFactory::class], self::LEAKED_PASSWORD_TIMEOUT_SECONDS));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Regla de contrasenas de todo el proyecto: registro, nueva contrasena, perfil y cuentas de administradores.
        // La app y el panel muestran la misma lista; los mensajes en español estan en App\Support\PasswordPolicy.
        // Ademas se rechazan las contrasenas que aparecen en filtraciones conocidas: solo se envian a Have I Been Pwned
        // los primeros 5 caracteres de su huella SHA-1, nunca la contrasena (auth.check_leaked_passwords).
        Password::defaults(function () {
            $rule = Password::min(8)->mixedCase()->numbers()->symbols();

            return config('auth.check_leaked_passwords') ? $rule->uncompromised() : $rule;
        });

        // Tres limites a la vez: 5 intentos por minuto para un mismo correo desde una IP, 20 por minuto desde
        // una IP en total, para que tampoco sirva probar una contrasena comun contra muchos correos distintos, y
        // 10 por hora para un mismo correo venga de donde venga, para que cambiar de IP no de mas oportunidades.
        // Cuentan todos los intentos, no solo los fallidos, y aplican igual exista o no la cuenta.
        RateLimiter::for('auth-login', function (Request $request): array {
            $correo = strtolower((string) $request->input('correo'));

            $limits = [
                Limit::perMinute(5)->by($request->ip().'|'.$correo),
                Limit::perMinute(self::LOGIN_ATTEMPTS_PER_IP)->by('ip:'.$request->ip()),
            ];

            // Sin correo la peticion no pasa la validacion; asi no comparten un mismo contador todas las que llegan vacias.
            if ($correo !== '') {
                $limits[] = Limit::perHour(self::LOGIN_ATTEMPTS_PER_ACCOUNT_PER_HOUR)->by('correo:'.$correo);
            }

            return $limits;
        });

        // Tope general de la API con sesion iniciada, por cuenta. El uso normal queda muy por debajo (las apps
        // consultan avisos cada 20 o 30 segundos); frena a un programa que la recorra o la sature con un token.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(self::API_REQUESTS_PER_MINUTE)
            ->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip()));

        RateLimiter::for('auth-register', fn (Request $request): Limit => Limit::perMinute(3)->by($request->ip()));
        // Retos del captcha: la app pide uno al abrir el formulario y otro despues de cada envio.
        RateLimiter::for('captcha', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        // Codigos de la verificacion en dos pasos (administrador general) por IP. Ademas, cada cuenta aguanta 10 fallos
        // por hora (TwoFactorService), vengan de donde vengan.
        RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('auth-forgot-password', fn (Request $request): Limit => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('auth-reset-password', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));

        // Verificar el correo: pocos codigos por hora (cada uno es un correo que sale) y pocos intentos por minuto.
        // Ademas, cada codigo aguanta 5 intentos y entre un envio y otro hay que esperar (EmailVerificationService).
        RateLimiter::for('email-code-send', fn (Request $request): Limit => Limit::perHour(10)->by('user:'.$request->user()?->id));
        RateLimiter::for('email-code-verify', fn (Request $request): Limit => Limit::perMinute(10)->by('user:'.$request->user()?->id));

        // Eliminar la cuenta pide la contrasena: con una sesion robada no se pueden probar contrasenas sin limite.
        RateLimiter::for('account-delete', fn (Request $request): Limit => Limit::perMinute(5)->by('user:'.$request->user()?->id));

        RateLimiter::for('qr-redeem', function (Request $request): Limit {
            $userKey = $request->user()?->id ? 'user:'.$request->user()->id : 'guest';

            return Limit::perMinute(10)->by($request->ip().'|'.$userKey);
        });

        RateLimiter::for('redemption-create', function (Request $request): Limit {
            $userKey = $request->user()?->id ? 'user:'.$request->user()->id : 'guest';

            return Limit::perMinute(10)->by($request->ip().'|'.$userKey);
        });

        Gate::define('admin-general', fn (User $user) => $user->hasRole('ADMINISTRADOR_GENERAL'));
        Gate::define('admin-business', fn (User $user) => $user->hasRole('ADMINISTRADOR_NEGOCIO'));
        Gate::define('admin-any', fn (User $user) => $user->hasRole('ADMINISTRADOR_GENERAL', 'ADMINISTRADOR_NEGOCIO'));
    }
}
