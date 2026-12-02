<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ConfirmTwoFactorRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\TwoFactorService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configurar la verificacion en dos pasos de una cuenta del panel (obligatoria). Son las unicas rutas del panel que
 * acepta la sesion de una cuenta que aun no la configura (ver RoleMiddleware).
 */
class TwoFactorController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly TwoFactorService $twoFactor)
    {
    }

    // Paso 1: clave nueva y codigo QR para agregar la cuenta en la app de autenticacion.
    public function setup(Request $request): JsonResponse
    {
        return $this->success('Agrega la cuenta en tu app de autenticación.', $this->twoFactor->startSetup($request->user()))
            ->header('Cache-Control', 'no-store');
    }

    // Paso 2: el primer codigo de la app la activa. Las sesiones anteriores se cierran y se entrega una completa,
    // junto con los codigos de respaldo (solo se muestran esta vez).
    public function confirm(ConfirmTwoFactorRequest $request): JsonResponse
    {
        $user = $request->user();
        $recoveryCodes = $this->twoFactor->confirmSetup($user, $request->validated()['codigo']);
        $token = $user->createToken(AuthService::APP_PANEL)->plainTextToken;

        return $this->success('Verificación en dos pasos activada.', [
            'user' => new UserResource($user->fresh()->load(['role', 'legalAcceptances'])),
            'token' => $token,
            'codigos_respaldo' => $recoveryCodes,
        ])->header('Cache-Control', 'no-store');
    }
}
