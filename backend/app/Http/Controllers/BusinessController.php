<?php

namespace App\Http\Controllers;

use App\Http\Requests\Business\RetireBusinessRequest;
use App\Http\Requests\Business\StoreBusinessRequest;
use App\Http\Requests\Business\UpdateBusinessRequest;
use App\Http\Resources\BusinessResource;
use App\Models\Business;
use App\Services\BusinessLifecycleService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class BusinessController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly BusinessLifecycleService $lifecycle)
    {
    }

    public function index(Request $request): JsonResponse
    {
        // Los dados de baja van al final: asi no desplazan a los que siguen en la plataforma.
        $query = Business::query()->orderByRaw('fecha_baja is not null')->orderBy('nombre');

        // El administrador de negocio solo ve el suyo.
        if ($request->user()->hasRole('ADMINISTRADOR_NEGOCIO')) {
            $query->whereKey($request->user()->negocio_id);
        }

        // La pantalla Negocios del panel pide mas por pagina para listar tambien los dados de baja.
        $businesses = $query->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return $this->success('Negocios listados correctamente.', BusinessResource::collection($businesses));
    }

    public function show(Request $request, Business $business): JsonResponse
    {
        if ($request->user()->hasRole('ADMINISTRADOR_NEGOCIO') && $request->user()->negocio_id !== $business->id) {
            return $this->error('No tienes permiso para acceder a este negocio.', null, 403);
        }

        return $this->success('Negocio obtenido correctamente.', new BusinessResource($business));
    }

    public function store(StoreBusinessRequest $request): JsonResponse
    {
        $business = Business::query()->create([
            ...$request->validated(),
            'fecha_registro' => now(),
            'estado' => $request->validated()['estado'] ?? true,
        ]);

        return $this->success('Negocio creado correctamente.', new BusinessResource($business), 201);
    }

    public function update(UpdateBusinessRequest $request, Business $business): JsonResponse
    {
        if ($request->user()->hasRole('ADMINISTRADOR_NEGOCIO') && $request->user()->negocio_id !== $business->id) {
            return $this->error('No tienes permiso para editar este negocio.', null, 403);
        }

        // El estado no se edita aqui: suspender y reactivar tienen su propio camino (PATCH /status),
        // que tambien cancela canjes y QR y cierra sesiones.
        if ($request->has('estado')) {
            return $request->user()->hasRole('ADMINISTRADOR_NEGOCIO')
                ? $this->error('Solo el administrador general puede activar o desactivar negocios.', null, 403)
                : $this->error('El estado del negocio se cambia con Suspender o Reactivar.', null, 422);
        }

        if ($business->isRetired()) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $business->update($request->validated());

        return $this->success('Negocio actualizado correctamente.', new BusinessResource($business->fresh()));
    }

    /**
     * Lo que pasaria al suspender o dar de baja el negocio, para mostrarlo antes de confirmar.
     */
    public function impact(Business $business): JsonResponse
    {
        return $this->success('Impacto calculado correctamente.', $this->lifecycle->impact($business));
    }

    /**
     * `estado: false` suspende el negocio y `estado: true` lo reactiva.
     */
    public function updateStatus(Request $request, Business $business): JsonResponse
    {
        $validated = $request->validate([
            'estado' => ['required', 'boolean'],
        ]);

        try {
            if ($validated['estado']) {
                $this->lifecycle->reactivate($business);
                $summary = null;
            } else {
                $summary = $this->lifecycle->suspend($business);
            }
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        return $this->success($validated['estado'] ? 'Negocio reactivado correctamente.' : 'Negocio suspendido correctamente.', [
            ...(new BusinessResource($business->fresh()))->resolve($request),
            // Lo que se hizo al suspender (canjes cancelados, puntos devueltos, QR cancelados...); null al reactivar.
            'resumen' => $summary,
        ]);
    }

    /**
     * Baja definitiva. Exige escribir el nombre del negocio en `confirmacion`.
     */
    public function retire(RetireBusinessRequest $request, Business $business): JsonResponse
    {
        $validated = $request->validated();

        try {
            $summary = $this->lifecycle->retire($business, $validated['confirmacion'], $validated['motivo'] ?? null, $request->user());
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        $deleted = $summary['eliminado_por_completo'];

        return $this->success($deleted ? 'El negocio no tenía historial y se eliminó por completo.' : 'Negocio dado de baja correctamente.', [
            'negocio' => $deleted ? null : (new BusinessResource($business->fresh()))->resolve($request),
            'resumen' => $summary,
        ]);
    }
}
