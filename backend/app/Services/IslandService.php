<?php

namespace App\Services;

use App\Models\Business;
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

    /**
     * Piezas del catalogo con su estado para el cliente. Primero las que se ganan por nivel y al final las de
     * regalo: las que ya tiene (con el negocio que se la dio) y las que aun puede ganar comprando en un negocio
     * activo. Una pieza de regalo que nadie regala, o de un negocio que ya le dio otra, no se muestra.
     */
    public function getCatalog(User $user): array
    {
        $userLevel = $this->battlePassService->currentLevel($user);

        $elements = IslandElement::query()
            ->where('estado', true)
            ->orderBy('es_regalo')
            ->orderBy('nivel_requerido')
            ->orderBy('id')
            ->get();

        // elemento_id => negocio que la regalo (null en las que se ganan por nivel).
        $unlocked = UserIslandElement::query()
            ->where('usuario_id', $user->id)
            ->pluck('negocio_id', 'elemento_id');

        // Negocios activos que regalan una pieza, por pieza.
        $givers = Business::query()
            ->whereNotNull('elemento_regalo_id')
            ->where('estado', true)
            ->get(['id', 'nombre', 'elemento_regalo_id'])
            ->keyBy('elemento_regalo_id');

        $giftedBy = $unlocked->filter()->unique()->values();
        $origins = Business::query()->whereIn('id', $giftedBy)->pluck('nombre', 'id');

        return $elements->map(function (IslandElement $element) use ($userLevel, $unlocked, $givers, $giftedBy, $origins): ?array {
            $owned = $unlocked->has($element->id);
            $business = null;

            if (! $element->es_regalo) {
                $status = $owned ? 'DESBLOQUEADO' : ($userLevel >= (int) $element->nivel_requerido ? 'DISPONIBLE' : 'BLOQUEADO');
            } elseif ($owned) {
                $status = 'DESBLOQUEADO';
                $originId = $unlocked->get($element->id);
                $business = $originId !== null ? ['id' => (int) $originId, 'nombre' => $origins->get($originId)] : null;
            } else {
                $giver = $givers->get($element->id);

                // Nadie la regala, o ese negocio ya le dio su regalo (una pieza anterior): no la puede ganar.
                if ($giver === null || $giftedBy->contains($giver->id)) {
                    return null;
                }

                $status = 'BLOQUEADO';
                $business = ['id' => $giver->id, 'nombre' => $giver->nombre];
            }

            return [
                'id' => $element->id,
                'nombre' => $element->nombre,
                'categoria' => $element->categoria,
                'descripcion' => $element->descripcion,
                'recurso' => $element->recurso,
                // Las piezas de regalo no se ganan por nivel.
                'nivel_requerido' => $element->es_regalo ? null : $element->nivel_requerido,
                'estado_usuario' => $status,
                'es_regalo' => (bool) $element->es_regalo,
                // En las de regalo: el negocio que se la dio, o el que la regala si aun no la tiene.
                'negocio_id' => $business['id'] ?? null,
                'negocio_nombre' => $business['nombre'] ?? null,
            ];
        })->filter()->values()->all();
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

            if ($element->es_regalo) {
                throw new RuntimeException('Esta pieza es un regalo: se gana comprando en el negocio que la regala.');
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
