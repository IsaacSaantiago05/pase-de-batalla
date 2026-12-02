<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad de todas las respuestas del servidor.
 */
class SecurityHeaders
{
    // La API solo entrega JSON e imagenes: una respuesta suya no debe poder cargar ni ejecutar nada.
    public const API_CONTENT_POLICY = "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'";

    public const STRICT_TRANSPORT = 'max-age=31536000';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // El navegador no adivina el tipo de un archivo: respeta el que declara la respuesta.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Ninguna pagina puede mostrar esta respuesta dentro de un marco.
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->is('api/*')) {
            $response->headers->set('Content-Security-Policy', self::API_CONTENT_POLICY);
        }

        // Solo por https: le dice al navegador que durante un año no vuelva a intentar http con este servidor.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', self::STRICT_TRANSPORT);
        }

        // PHP anuncia su version en esta cabecera si `expose_php` sigue activo en php.ini.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
