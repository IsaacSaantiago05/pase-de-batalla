<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ConfirmTwoFactorRequest;
use App\Http\Requests\Auth\ReauthenticateTwoFactorRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\TwoFactorService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Verificacion en dos pasos de una cuenta del panel (obligatoria). `setup` y `confirm` son las unicas rutas del panel
 * que acepta la sesion de una cuenta que aun no la configura (ver RoleMiddleware); las demas son para la que ya la
 * tiene: consultarla, cambiar de telefono y pedir codigos de respaldo nuevos.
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

    // "Mi cuenta": si esta activa, desde cuando y cuantos codigos de respaldo le quedan.
    public function status(Request $request): JsonResponse
    {
        return $this->success('Estado de la verificación en dos pasos.', $this->twoFactor->status($request->user()));
    }

    // Codigos de respaldo nuevos, con la contraseña y un codigo. Los anteriores dejan de servir.
    public function regenerateRecoveryCodes(ReauthenticateTwoFactorRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->reauthenticate($request);

        return $this->success('Códigos de respaldo nuevos. Los anteriores ya no sirven.', [
            'codigos_respaldo' => $this->twoFactor->regenerateRecoveryCodes($user),
        ])->header('Cache-Control', 'no-store');
    }

    // Cambiar de telefono, paso 1: con la contraseña y un codigo, la clave nueva y su codigo QR.
    public function startChange(ReauthenticateTwoFactorRequest $request): JsonResponse
    {
        $this->reauthenticate($request);

        return $this->success('Agrega la cuenta en la app de tu teléfono nuevo.', $this->twoFactor->startChange($request->user()))
            ->header('Cache-Control', 'no-store');
    }

    // Cambiar de telefono, paso 2: el primer codigo del telefono nuevo. Se cierran las demas sesiones (esta sigue).
    public function confirmChange(ConfirmTwoFactorRequest $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentAccessToken();
        $recoveryCodes = $this->twoFactor->confirmChange($user, $request->validated()['codigo'], $current instanceof PersonalAccessToken ? $current->getKey() : null);

        return $this->success('Listo: la verificación en dos pasos ya usa tu teléfono nuevo. Se cerraron tus otras sesiones.', [
            'codigos_respaldo' => $recoveryCodes,
        ])->header('Cache-Control', 'no-store');
    }

    private function reauthenticate(ReauthenticateTwoFactorRequest $request): void
    {
        $data = $request->validated();
        $this->twoFactor->reauthenticate($request->user(), $data['password_actual'], $data['codigo'] ?? null, $data['codigo_respaldo'] ?? null);
    }
}
