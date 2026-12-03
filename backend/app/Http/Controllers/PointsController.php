<?php

namespace App\Http\Controllers;

use App\Http\Requests\Points\AdjustPointsRequest;
use App\Models\PointMovement;
use App\Http\Resources\Points\PointMovementResource;
use App\Models\User;
use App\Services\BattlePassService;
use App\Services\PointsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PointsController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly PointsService $pointsService,
        private readonly BattlePassService $battlePassService,
    ) {
    }

    public function balance(Request $request): JsonResponse
    {
        $user = $request->user();
        $balance = $this->pointsService->getUserBalance($user);

        return $this->success('Saldo global obtenido correctamente.', [
            'usuario_id' => $user->id,
            'saldo_global' => $balance,
            'puntos_acumulados' => $this->pointsService->getUserEarnedPoints($user),
            'nivel' => $this->battlePassService->currentLevel($user),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $history = $this->pointsService->getUserHistory($request->user());

        return $this->success('Historial de puntos obtenido correctamente.', PointMovementResource::collection($history));
    }

    public function businessHistory(Request $request): JsonResponse
    {
        $actor = $request->user();

        if ($actor->hasRole('ADMINISTRADOR_GENERAL')) {
            // El administrador general no tiene negocio propio: sin `negocio_id` ve los movimientos de toda la
            // plataforma y con `negocio_id` los de ese negocio.
            $validated = $request->validate(
                ['negocio_id' => ['nullable', 'integer', 'exists:negocios,id']],
                ['negocio_id.integer' => 'El negocio indicado no es válido.', 'negocio_id.exists' => 'El negocio indicado no existe.'],
            );
            $businessId = isset($validated['negocio_id']) ? (int) $validated['negocio_id'] : null;
        } else {
            // El administrador de negocio solo ve los de su negocio, aunque pida otro.
            $businessId = (int) ($actor->negocio_id ?? 0);

            if ($businessId === 0) {
                return $this->error('Debes indicar un negocio para consultar historial.', null, 422);
            }
        }

        $history = $this->pointsService->getBusinessHistory($businessId);

        return $this->success('Historial de puntos del negocio obtenido correctamente.', PointMovementResource::collection($history));
    }

    public function adjust(AdjustPointsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $movement = $this->pointsService->adjustPoints(
                $request->user(),
                $validated['correo'],
                (int) $validated['cantidad'],
                $validated['motivo'],
                isset($validated['negocio_id']) ? (int) $validated['negocio_id'] : null,
            );
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        $targetUser = User::query()->findOrFail($movement->usuario_id);

        return $this->success('Ajuste de puntos registrado correctamente.', [
            'movimiento' => new PointMovementResource($movement),
            'saldo_global' => $this->pointsService->getUserBalance($targetUser),
        ], 201);
    }

    public function adjustments(Request $request): JsonResponse
    {
        $adjustments = PointMovement::query()
            ->with(['user:id,nombre', 'grantedBy:id,nombre'])
            ->where('tipo', 'AJUSTE')
            ->whereNotNull('otorgado_por')
            ->orderByDesc('id')
            ->paginate(20);

        return $this->success('Ajustes de puntos obtenidos correctamente.', PointMovementResource::collection($adjustments));
    }
}
