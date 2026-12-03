<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rewards\StoreRewardRequest;
use App\Http\Requests\Rewards\UpdateRewardRequest;
use App\Http\Requests\UploadImageRequest;
use App\Http\Resources\RewardResource;
use App\Models\Business;
use App\Models\Reward;
use App\Support\ApiResponse;
use App\Support\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RewardController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();

        $query = Reward::query()->with('business')->orderByDesc('id');

        if ($actor->hasRole('CLIENTE')) {
            $this->visibleToClients($query);
            if ($request->filled('negocio_id')) {
                $query->where('negocio_id', $request->integer('negocio_id'));
            }
        } elseif ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            $query->where('negocio_id', $actor->negocio_id);
        } elseif ($request->filled('negocio_id')) {
            $query->where('negocio_id', $request->integer('negocio_id'));
        }

        // ?per_page entre 1 y 100 (20 si no se indica) y ?page para "Ver mas".
        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return $this->success('Recompensas obtenidas correctamente.', RewardResource::collection($query->paginate($perPage)));
    }

    /**
     * Totales de las recompensas que gestiona quien pregunta, para el panel: como la lista llega de 20 en 20 ("Ver
     * mas"), el encabezado y el aviso de agotadas no se pueden contar con lo que ya esta en pantalla. `total`: todas;
     * `agotadas`: activas sin existencias (los clientes no las ven). El administrador de negocio cuenta las suyas; el
     * general, todas o las de `negocio_id`.
     */
    public function summary(Request $request): JsonResponse
    {
        $actor = $request->user();
        $query = Reward::query();

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            $query->where('negocio_id', $actor->negocio_id);
        } elseif ($request->filled('negocio_id')) {
            $query->where('negocio_id', $request->integer('negocio_id'));
        }

        return $this->success('Resumen de recompensas obtenido correctamente.', [
            'total' => (clone $query)->count(),
            'agotadas' => (clone $query)->where('estado', true)->where('cantidad_disponible', '<=', 0)->count(),
        ]);
    }

    /**
     * Una recompensa por id, para abrirla por enlace sin depender de la pagina de la lista en que aparece. El
     * cliente solo ve las que puede canjear; el administrador de negocio, solo las de su negocio.
     */
    public function show(Request $request, int $reward): JsonResponse
    {
        $actor = $request->user();
        $query = Reward::query()->with('business')->whereKey($reward);

        if ($actor->hasRole('CLIENTE')) {
            $this->visibleToClients($query);
        }

        $found = $query->first();
        if ($found === null) {
            return $this->error('La recompensa no existe o ya no está disponible.', null, 404);
        }

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO') && $actor->negocio_id !== $found->negocio_id) {
            return $this->error('No puedes consultar recompensas de otro negocio.', null, 403);
        }

        return $this->success('Recompensa obtenida correctamente.', new RewardResource($found));
    }

    // Lo que el cliente puede ver: activas, con existencias y de un negocio que no este suspendido ni dado de baja.
    private function visibleToClients($query): void
    {
        $query->where('estado', true)
            ->where('cantidad_disponible', '>', 0)
            ->whereHas('business', fn ($business) => $business->where('estado', true));
    }

    public function store(StoreRewardRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $businessId = $this->resolveBusinessId($request, $validated['negocio_id'] ?? null);
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        $reward = Reward::query()->create([
            'negocio_id' => $businessId,
            'nombre' => $validated['nombre'],
            'descripcion' => $validated['descripcion'] ?? null,
            'puntos_requeridos' => (int) $validated['puntos_requeridos'],
            'cantidad_disponible' => (int) $validated['cantidad_disponible'],
            'estado' => array_key_exists('estado', $validated) ? (bool) $validated['estado'] : true,
        ]);

        return $this->success('Recompensa creada correctamente.', new RewardResource($reward->load('business')), 201);
    }

    public function update(UpdateRewardRequest $request, Reward $reward): JsonResponse
    {
        $actor = $request->user();
        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO') && $actor->negocio_id !== $reward->negocio_id) {
            return $this->error('No puedes editar recompensas de otro negocio.', null, 403);
        }

        $validated = $request->validated();
        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO') && array_key_exists('negocio_id', $validated)) {
            unset($validated['negocio_id']);
        }

        // Ni se edita la recompensa de un negocio dado de baja ni se le pasa una recompensa de otro.
        if ($this->isRetired($reward) || Business::isRetiredId($validated['negocio_id'] ?? null)) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $reward->update($validated);

        return $this->success('Recompensa actualizada correctamente.', new RewardResource($reward->fresh()->load('business')));
    }

    public function updateStatus(Request $request, Reward $reward): JsonResponse
    {
        $actor = $request->user();
        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO') && $actor->negocio_id !== $reward->negocio_id) {
            return $this->error('No puedes modificar recompensas de otro negocio.', null, 403);
        }

        if ($this->isRetired($reward)) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $validated = $request->validate([
            'estado' => ['required', 'boolean'],
        ]);

        $reward->update([
            'estado' => (bool) $validated['estado'],
        ]);

        return $this->success('Estado de recompensa actualizado correctamente.', new RewardResource($reward->fresh()->load('business')));
    }

    /**
     * Sube o cambia la foto del articulo de la recompensa.
     */
    public function updatePhoto(UploadImageRequest $request, Reward $reward): JsonResponse
    {
        if ($this->isForeign($request, $reward)) {
            return $this->error('No puedes modificar recompensas de otro negocio.', null, 403);
        }

        if ($this->isRetired($reward)) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $previous = $reward->foto;

        // `foto` no es asignable en masa: solo cambia por aqui, con una imagen ya validada.
        $reward->forceFill(['foto' => MediaStorage::store($request->file('imagen'), MediaStorage::REWARDS)])->save();

        // La foto anterior ya no se usa: se borra para no acumular archivos.
        MediaStorage::delete($previous);

        return $this->success('Foto de la recompensa actualizada correctamente.', new RewardResource($reward->fresh()->load('business')));
    }

    public function deletePhoto(Request $request, Reward $reward): JsonResponse
    {
        if ($this->isForeign($request, $reward)) {
            return $this->error('No puedes modificar recompensas de otro negocio.', null, 403);
        }

        if ($this->isRetired($reward)) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $previous = $reward->foto;
        $reward->forceFill(['foto' => null])->save();
        MediaStorage::delete($previous);

        return $this->success('Foto de la recompensa eliminada correctamente.', new RewardResource($reward->fresh()->load('business')));
    }

    private function isForeign(Request $request, Reward $reward): bool
    {
        $actor = $request->user();

        return $actor->hasRole('ADMINISTRADOR_NEGOCIO') && $actor->negocio_id !== $reward->negocio_id;
    }

    /**
     * Las recompensas de un negocio dado de baja quedan de solo lectura.
     */
    private function isRetired(Reward $reward): bool
    {
        return (bool) $reward->business?->isRetired();
    }

    private function resolveBusinessId(Request $request, int|string|null $requestedBusinessId): int
    {
        $actor = $request->user();

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            if ($actor->negocio_id === null) {
                throw new RuntimeException('El administrador no tiene negocio asignado.');
            }

            if ($requestedBusinessId !== null && (int) $requestedBusinessId !== (int) $actor->negocio_id) {
                throw new RuntimeException('No puedes crear recompensas para otro negocio.');
            }

            return (int) $actor->negocio_id;
        }

        if ($requestedBusinessId === null || (int) $requestedBusinessId <= 0) {
            throw new RuntimeException('Debes indicar un negocio para crear la recompensa.');
        }

        if (Business::isRetiredId($requestedBusinessId)) {
            throw new RuntimeException(Business::RETIRED_MESSAGE);
        }

        return (int) $requestedBusinessId;
    }
}
