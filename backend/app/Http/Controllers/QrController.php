<?php

namespace App\Http\Controllers;

use App\Http\Requests\Points\GenerateQrRequest;
use App\Http\Requests\Points\RedeemQrRequest;
use App\Http\Resources\Points\PointMovementResource;
use App\Http\Resources\Points\QrCodeResource;
use App\Models\QrCode;
use App\Services\BattlePassService;
use App\Services\PointsService;
use App\Services\QrService;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class QrController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly QrService $qrService,
        private readonly PointsService $pointsService,
        private readonly BattlePassService $battlePassService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $businessId = $request->filled('negocio_id') ? (int) $request->query('negocio_id') : null;

        // ?estado=ACTIVO,UTILIZADO deja fuera los que nadie canjeo (expirados y cancelados).
        $statuses = collect(explode(',', (string) $request->query('estado', '')))
            ->map(fn (string $status) => strtoupper(trim($status)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (array_diff($statuses, QrCode::STATUSES) !== []) {
            return $this->error('El estado indicado no es válido. Usa ACTIVO, UTILIZADO, EXPIRADO o CANCELADO.', null, 422);
        }

        $codes = $this->qrService->listForActor($actor, $businessId, $statuses);

        return $this->success('Códigos QR obtenidos correctamente.', QrCodeResource::collection($codes));
    }

    public function show(Request $request, int $qrCode): JsonResponse
    {
        try {
            $code = $this->qrService->getForActor($request->user(), $qrCode);
        } catch (AuthorizationException $exception) {
            return $this->error($exception->getMessage(), null, 403);
        } catch (ModelNotFoundException $exception) {
            return $this->error($exception->getMessage(), null, 404);
        }

        // Con el nombre de quien lo canjeo: la pantalla del cajero lo consulta mientras muestra el QR.
        return $this->success('Código QR obtenido correctamente.', new QrCodeResource($code->load('usedBy:id,nombre')));
    }

    public function image(Request $request, int $qrCode): JsonResponse
    {
        try {
            $payload = $this->qrService->getImagePayloadForActor($request->user(), $qrCode);
        } catch (AuthorizationException $exception) {
            return $this->error($exception->getMessage(), null, 403);
        } catch (ModelNotFoundException $exception) {
            return $this->error($exception->getMessage(), null, 404);
        }

        return $this->success('Imagen QR generada correctamente.', $payload);
    }

    public function generate(GenerateQrRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $qrCode = $this->qrService->generate(
                $request->user(),
                (int) $validated['puntos'],
                isset($validated['negocio_id']) ? (int) $validated['negocio_id'] : null,
            );
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        return $this->success('Código QR generado correctamente.', new QrCodeResource($qrCode), 201);
    }

    public function cancel(Request $request, int $qrCode): JsonResponse
    {
        try {
            $code = $this->qrService->cancel($request->user(), $qrCode);
        } catch (AuthorizationException $exception) {
            return $this->error($exception->getMessage(), null, 403);
        } catch (ModelNotFoundException $exception) {
            return $this->error($exception->getMessage(), null, 404);
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        return $this->success('Código QR cancelado correctamente.', new QrCodeResource($code));
    }

    public function redeem(RedeemQrRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $movement = $this->qrService->redeem($request->user(), $validated['token']);
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        $earnedPoints = $this->pointsService->getUserEarnedPoints($request->user());

        return $this->success('Código QR canjeado correctamente.', [
            'movimiento' => new PointMovementResource($movement),
            'saldo_global' => $this->pointsService->getUserBalance($request->user()),
            // Nivel antes y despues de sumar estos puntos, para avisar al cliente cuando sube de nivel.
            'nivel_anterior' => $this->battlePassService->levelForPoints($earnedPoints - (int) $movement->cantidad),
            'nivel' => $this->battlePassService->levelForPoints($earnedPoints),
        ], 201);
    }
}
