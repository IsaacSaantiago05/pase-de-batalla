<?php

namespace App\Http\Middleware;

use App\Services\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    private const TWO_FACTOR_SETUP_ROUTES = ['two-factor.setup', 'two-factor.confirm'];

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado o usuario inactivo.',
                'data' => null,
            ], 401);
        }

        // Sesion que seguia abierta de un administrador cuyo negocio se suspendio o se dio de baja.
        $blocked = $user->businessAccessBlockedMessage();
        if ($blocked !== null) {
            return response()->json([
                'success' => false,
                'message' => $blocked,
                'data' => null,
            ], 401);
        }

        // Sesion de un administrador general que aun no configura la verificacion en dos pasos: solo sirve para
        // configurarla (ademas de /auth/me, /auth/terms y /auth/logout, que no pasan por aqui).
        if (TwoFactorService::isSetupOnlyToken($user->currentAccessToken()) && ! $request->routeIs(...self::TWO_FACTOR_SETUP_ROUTES)) {
            return response()->json([
                'success' => false,
                'message' => TwoFactorService::SETUP_REQUIRED,
                'data' => ['dos_factores_pendiente' => true],
            ], 403);
        }

        if (! $user->hasRole(...$roles)) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para realizar esta acción.',
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
