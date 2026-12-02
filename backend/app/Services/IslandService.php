<?php

namespace App\Services;

use App\Models\IslandConfiguration;
use App\Models\IslandElement;
use App\Models\User;
use App\Models\UserIslandElement;
use App\Support\IslandGrid;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class IslandService
{
    // El nivel_requerido de cada pieza es un nivel del pase de batalla (1 = recien registrado).
    public function __construct(private readonly BattlePassService $battlePassService)
    {
    }

    public function getCatalog(User $user): array
    {
        $userLevel = $this->battlePassService->currentLevel($user);

        $elements = IslandElement::query()
            ->where('estado', true)
            ->orderBy('nivel_requerido')
            ->orderBy('id')
            ->get();

        $unlockedIds = UserIslandElement::query()
            ->where('usuario_id', $user->id)
            ->pluck('elemento_id')
            ->all();

        return $elements->map(function (IslandElement $element) use ($userLevel, $unlockedIds): array {
            $status = 'BLOQUEADO';

            if (in_array($element->id, $unlockedIds, true)) {
                $status = 'DESBLOQUEADO';
            } elseif ($userLevel >= (int) $element->nivel_requerido) {
                $status = 'DISPONIBLE';
            }

            return [
                'id' => $element->id,
                'nombre' => $element->nombre,
                'categoria' => $element->categoria,
                'descripcion' => $element->descripcion,
                'recurso' => $element->recurso,
                'nivel_requerido' => $element->nivel_requerido,
                'estado_usuario' => $status,
            ];
        })->values()->all();
    }

    public function getLayout(User $user): array
    {
        $items = IslandConfiguration::query()
            ->with('element:id,nombre,categoria,recurso')
            ->where('usuario_id', $user->id)
            ->where('estado', true)
            ->orderBy('id')
            ->get();

        return $items->map(static function (IslandConfiguration $item): array {
            return [
                'id' => $item->id,
                'elemento_id' => $item->elemento_id,
                'elemento' => [
                    'id' => $item->element?->id,
                    'nombre' => $item->element?->nombre,
                    'categoria' => $item->element?->categoria,
                    'recurso' => $item->element?->recurso,
                ],
                'posicion_x' => (float) $item->posicion_x,
                'posicion_y' => (float) $item->posicion_y,
                'posicion_z' => $item->posicion_z !== null ? (float) $item->posicion_z : null,
                'rotacion' => (int) $item->rotacion,
                'estado' => (bool) $item->estado,
            ];
        })->values()->all();
    }

    /**
     * Tamaño de la isla del cliente segun su nivel (ver App\Support\IslandGrid).
     *
     * @return array{nivel: int, etapa: string, radio: float, casillas: int}
     */
    public function getIsland(User $user): array
    {
        $level = $this->battlePassService->currentLevel($user);
        $stage = IslandGrid::stage($level);

        return [
            'nivel' => $level,
            'etapa' => $stage['etapa'],
            'radio' => $stage['radio'],
            'casillas' => IslandGrid::cellCount($level),
        ];
    }

    public function unlockElement(User $user, int $elementId): array
    {
        return DB::transaction(function () use ($user, $elementId) {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $element = IslandElement::query()->lockForUpdate()->find($elementId);

            if ($element === null || ! $element->estado) {
                throw new ModelNotFoundException('El elemento de isla no existe o está inactivo.');
            }

            $userLevel = $this->battlePassService->currentLevel($lockedUser);
            if ($userLevel < (int) $element->nivel_requerido) {
                throw new RuntimeException('Tu nivel actual no permite desbloquear este elemento.');
            }

            $unlock = UserIslandElement::query()->firstOrCreate(
                [
                    'usuario_id' => $lockedUser->id,
                    'elemento_id' => $element->id,
                ],
                [
                    'fecha_desbloqueo' => now(),
                ],
            );

            return [
                'created' => $unlock->wasRecentlyCreated,
                'unlock' => $unlock,
                'element' => $element,
            ];
        });
    }

    /**
     * Pone (o mueve) una pieza desbloqueada en una casilla de la isla. Cada pieza ocupa una casilla y cada
     * casilla tiene a lo mas una pieza.
     */
    public function updateLayout(User $user, int $elementId, int $x, int $y, int $rotation): IslandConfiguration
    {
        return DB::transaction(function () use ($user, $elementId, $x, $y, $rotation) {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            $unlocked = UserIslandElement::query()
                ->lockForUpdate()
                ->where('usuario_id', $lockedUser->id)
                ->where('elemento_id', $elementId)
                ->first();

            if ($unlocked === null) {
                throw new RuntimeException('Debes desbloquear la pieza antes de colocarla.');
            }

            $level = $this->battlePassService->currentLevel($lockedUser);
            if (! IslandGrid::contains($x, $y, $level)) {
                throw new RuntimeException('Esa casilla está fuera de tu isla.');
            }

            $occupied = IslandConfiguration::query()
                ->where('usuario_id', $lockedUser->id)
                ->where('elemento_id', '!=', $elementId)
                ->where('estado', true)
                ->where('posicion_x', $x)
                ->where('posicion_y', $y)
                ->exists();

            if ($occupied) {
                throw new RuntimeException('Esa casilla ya tiene otra pieza.');
            }

            $configuration = IslandConfiguration::query()->updateOrCreate(
                [
                    'usuario_id' => $lockedUser->id,
                    'elemento_id' => $elementId,
                ],
                [
                    'posicion_x' => $x,
                    'posicion_y' => $y,
                    'posicion_z' => null,
                    'rotacion' => $rotation,
                    'estado' => true,
                ],
            );

            return $configuration->fresh()->load('element');
        });
    }

    /** Quita la pieza de la isla; sigue desbloqueada y se puede volver a colocar. */
    public function removeFromIsland(User $user, int $elementId): bool
    {
        return IslandConfiguration::query()
            ->where('usuario_id', $user->id)
            ->where('elemento_id', $elementId)
            ->delete() > 0;
    }
}
