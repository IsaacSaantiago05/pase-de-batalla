<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Support\TooManyAttempts;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        $middleware->append(SecurityHeaders::class);

        // Fuera del entorno local el servidor solo arma direcciones con el host de APP_URL (o los de
        // TRUSTED_HOSTS): si la peticion trae otro encabezado Host, responde 400 en cuanto se intenta usar.
        // Asi nadie consigue que una respuesta lleve direcciones con un dominio ajeno. Los proxies de confianza
        // se configuran en config/trustedproxy.php.
        $middleware->trustHosts(
            at: fn (): array => collect([parse_url((string) config('app.url'), PHP_URL_HOST), ...config('app.trusted_hosts', [])])
                ->filter()
                ->map(fn (string $host): string => '^'.preg_quote($host).'$')
                ->values()
                ->all(),
            subdomains: false,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Con varios errores de validacion Laravel agrega al mensaje "(and 1 more error)", en ingles. El mensaje
        // queda solo con el primer error; todos siguen en `errors`, por campo.
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $errors = $exception->errors();

            return response()->json([
                'message' => collect($errors)->flatten()->first() ?? 'Revisa los datos enviados.',
                'errors' => $errors,
            ], $exception->status);
        });

        // Limite de intentos: el mensaje de Laravel viene en ingles. Se responde con el mismo formato que el
        // resto de la API y se conservan las cabeceras (Retry-After y las de X-RateLimit).
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $headers = $exception->getHeaders();

            return response()->json([
                'success' => false,
                'message' => TooManyAttempts::message((int) ($headers['Retry-After'] ?? 60)),
                'data' => null,
            ], 429, $headers);
        });
    })->create();
