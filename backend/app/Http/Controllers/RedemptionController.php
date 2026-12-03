<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rewards\StoreRedemptionRequest;
use App\Http\Requests\Rewards\UpdateRedemptionStatusRequest;
use App\Http\Resources\RedemptionResource;
use App\Models\Redemption;
use App\Services\BattlePassService;
use App\Services\PointsService;
use App\Services\RedemptionService;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RedemptionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly RedemptionService $redemptionService,
        private readonly PointsService $pointsService,
        private readonly BattlePassService $battlePassService,
    ) {
    }

    public function myHistory(Request $request): JsonResponse
    {
        $rows = Redemption::query()
            ->with(['reward.business:id,nombre'])
            ->where('usuario_id', $request->user()->id)
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return $this->success('Historial de canjes obtenido correctamente.', RedemptionResource::collection($rows));
    }

    /**
     * Canjes del negocio. ?vista=por_atender trae los que faltan por entregar (pendientes y confirmados), del mas
     * viejo al mas nuevo, para que ninguno se quede olvidado; ?vista=historial, los entregados y cancelados, del
     * mas nuevo al mas viejo. Sin vista, todos del mas nuevo al mas viejo. Se pagina con ?per_page y ?page, o con
     * ?despues_de / ?antes_de (id del ultimo que ya se tiene).
     */
    public function businessHistory(Request $request): JsonResponse
    {
        $actor = $request->user();
        $view = (string) $request->query('vista', '');

        if (! in_array($view, ['', 'por_atender', 'historial'], true)) {
            return $this->error('La vista indicada no es válida. Usa por_atender o historial.', null, 422);
        }

        $query = Redemption::query()->with(['reward.business:id,nombre', 'user']);

        if ($view === 'por_atender') {
            $query->whereIn('estado', RedemptionService::UNDELIVERED)->orderBy('id');
        } elseif ($view === 'historial') {
            $query->whereNotIn('estado', RedemptionService::UNDELIVERED)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        // "Ver mas" pide lo que sigue despues del ultimo que ya tiene en pantalla, en lugar de un numero de
        // pagina: asi no se salta ninguno cuando los ya mostrados cambian de pestaña al confirmarlos o cancelarlos.
        if ($request->filled('despues_de')) {
            $query->where('id', '>', $request->integer('despues_de'));
        }
        if ($request->filled('antes_de')) {
            $query->where('id', '<', $request->integer('antes_de'));
        }

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            $query->whereHas('reward', fn ($subQuery) => $subQuery->where('negocio_id', $actor->negocio_id));
        } elseif ($request->filled('negocio_id')) {
            $businessId = $request->integer('negocio_id');
            $query->whereHas('reward', fn ($subQuery) => $subQuery->where('negocio_id', $businessId));
        }

        return $this->success('Canjes del negocio obtenidos correctamente.', RedemptionResource::collection($query->paginate($this->perPage($request))));
    }

    /**
     * Cuantos canjes faltan por entregar (pendientes y confirmados): el inicio del panel lo muestra en
     * "Gestionar canjes". El administrador de negocio cuenta solo los de su negocio; el general, todos.
     */
    public function businessSummary(Request $request): JsonResponse
    {
        $actor = $request->user();
        $query = Redemption::query()->whereIn('estado', RedemptionService::UNDELIVERED);

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            $query->whereHas('reward', fn ($subQuery) => $subQuery->where('negocio_id', $actor->negocio_id));
        }

        return $this->success('Resumen de canjes obtenido correctamente.', ['por_atender' => $query->count()]);
    }

    // Tamaño de pagina pedido (?per_page), entre 1 y 100; 20 si no se indica.
    private function perPage(Request $request): int
    {
        return min(max($request->integer('per_page', 20), 1), 100);
    }

    public function store(StoreRedemptionRequest $request): JsonResponse
    {
        try {
            $redemption = $this->redemptionService->create(
                $request->user(),
                (int) $request->validated()['recompensa_id'],
            );
        } catch (AuthorizationException $exception) {
            // Correo sin verificar (o cuenta que dejo de estar activa): no puede canjear.
            return $this->error($exception->getMessage(), null, 403);
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        } catch (ModelNotFoundException $exception) {
            return $this->error($exception->getMessage(), null, 404);
        }

        return $this->success('Canje creado correctamente.', [
            'canje' => new RedemptionResource($redemption),
            'saldo_global' => $this->pointsService->getUserBalance($request->user()),
            'nivel' => $this->battlePassService->currentLevel($request->user()),
        ], 201);
    }

    public function updateStatus(UpdateRedemptionStatusRequest $request, Redemption $redemption): JsonResponse
    {
        $validated = $request->validated();

        try {
            $updated = $this->redemptionService->updateStatus(
                $request->user(),
                $redemption->id,
                $validated['estado'],
                $validated['motivo'] ?? null,
            );
        } catch (AuthorizationException $exception) {
            return $this->error($exception->getMessage(), null, 403);
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        } catch (ModelNotFoundException $exception) {
            return $this->error($exception->getMessage(), null, 404);
        }

        return $this->success('Estado de canje actualizado correctamente.', new RedemptionResource($updated));
    }
}
