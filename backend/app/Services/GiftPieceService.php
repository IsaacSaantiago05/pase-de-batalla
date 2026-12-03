<?php

namespace App\Services;

use App\Models\Business;
use App\Models\IslandElement;
use App\Models\User;
use App\Models\UserIslandElement;
use App\Notifications\GiftPieceEarned;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Piezas de la isla que regalan los negocios.
 *
 * - Cada negocio elige una pieza de regalo y cada pieza es de un solo negocio.
 * - La eleccion es definitiva: una vez elegida, nadie la puede cambiar (tampoco el administrador general).
 * - El cliente recibe un regalo por negocio: al ganar puntos ahi por primera vez, o cuando el negocio elige su pieza
 *   si ya habia ganado puntos antes.
 * - Un negocio suspendido o dado de baja no regala: quien ya tiene su pieza la conserva.
 */
class GiftPieceService
{
    public const TAKEN_MESSAGE = 'Otro negocio ya regala esa pieza. Elige otra.';

    public const LOCKED_MESSAGE = 'Este negocio ya eligió su pieza de regalo y no se puede cambiar.';

    public const SUSPENDED_MESSAGE = 'El negocio está suspendido: no puede regalar piezas por ahora.';

    /**
     * Piezas que un negocio que aun no elige puede elegir: las de regalo que no son (ni fueron) de otro negocio.
     *
     * @return Collection<int, IslandElement>
     */
    public function options(Business $business): Collection
    {
        return IslandElement::query()
            ->where('es_regalo', true)
            ->where('estado', true)
            ->whereNotIn('id', $this->takenByOthers($business->id))
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Lo que muestra "Mi negocio": la pieza que regala o, si aun no elige, las que puede elegir y a cuantos clientes
     * les llegaria.
     *
     * @return array{pieza: ?IslandElement, opciones: Collection<int, IslandElement>, clientes_pendientes: int, clientes_con_regalo: int}
     */
    public function summary(Business $business): array
    {
        return [
            'pieza' => $business->giftPiece,
            // Ya eligio: no hay nada mas que escoger.
            'opciones' => $business->elemento_regalo_id === null ? $this->options($business) : new Collection(),
            // Ya ganaron puntos aqui y aun no tienen un regalo de este negocio: lo reciben cuando elija su pieza.
            'clientes_pendientes' => $this->pendingClients($business->id)->count(),
            'clientes_con_regalo' => UserIslandElement::query()->where('negocio_id', $business->id)->distinct()->count('usuario_id'),
        ];
    }

    /**
     * El negocio elige su pieza de regalo, una sola vez. Quien ya gano puntos ahi la recibe en ese momento.
     *
     * @return array{pieza: IslandElement, entregadas: int}
     */
    public function choose(Business $business, int $elementId): array
    {
        try {
            return DB::transaction(function () use ($business, $elementId): array {
                $locked = Business::query()->lockForUpdate()->findOrFail($business->id);

                if ($locked->isRetired()) {
                    throw new RuntimeException(Business::RETIRED_MESSAGE);
                }

                // La eleccion es definitiva. Se revisa con el negocio bloqueado: dos guardados a la vez no pasan.
                if ($locked->elemento_regalo_id !== null) {
                    throw new RuntimeException(self::LOCKED_MESSAGE);
                }

                if (! $locked->estado) {
                    throw new RuntimeException(self::SUSPENDED_MESSAGE);
                }

                $element = IslandElement::query()->where('es_regalo', true)->where('estado', true)->find($elementId);

                if ($element === null) {
                    throw new RuntimeException('Esa pieza no se puede regalar.');
                }

                if ($this->takenByOthers($locked->id)->contains($element->id)) {
                    throw new RuntimeException(self::TAKEN_MESSAGE);
                }

                $locked->update(['elemento_regalo_id' => $element->id]);

                $received = [];
                foreach ($this->pendingClients($locked->id)->get() as $client) {
                    if ($this->give($client->id, $element->id, $locked->id)) {
                        $received[] = $client;
                    }
                }

                $this->notifyAfterCommit($received, $element, $locked, false);

                return ['pieza' => $element, 'entregadas' => count($received)];
            });
        } catch (UniqueConstraintViolationException) {
            // Dos negocios eligieron la misma pieza a la vez: gana el primero.
            throw new RuntimeException(self::TAKEN_MESSAGE);
        }
    }

    /**
     * El cliente acaba de ganar puntos en el negocio: si es la primera vez (todavia no tiene un regalo suyo),
     * recibe la pieza que el negocio regala. Devuelve la pieza y el negocio, o null si no le toco nada.
     *
     * @return array{pieza: IslandElement, negocio: Business}|null
     */
    public function grantAfterPurchase(User $client, int $businessId): ?array
    {
        $business = Business::query()->find($businessId);

        // Lo mas comun: el negocio no regala nada o el cliente ya tiene su regalo. Se descarta sin bloquear nada.
        if ($business === null || ! $business->estado || $business->elemento_regalo_id === null || $this->hasGiftFrom($client->id, $business->id)) {
            return null;
        }

        return DB::transaction(function () use ($client, $businessId): ?array {
            // Con el negocio bloqueado no se puede suspender ni dar de baja a media entrega.
            $locked = Business::query()->lockForUpdate()->find($businessId);

            if ($locked === null || ! $locked->estado || $locked->elemento_regalo_id === null || $this->hasGiftFrom($client->id, $locked->id)) {
                return null;
            }

            $element = IslandElement::query()->where('es_regalo', true)->where('estado', true)->find($locked->elemento_regalo_id);

            if ($element === null || ! $this->give($client->id, $element->id, $locked->id)) {
                return null;
            }

            $this->notifyAfterCommit([$client], $element, $locked, true);

            return ['pieza' => $element, 'negocio' => $locked];
        });
    }

    /**
     * Lo que ve el cliente en el perfil del negocio: la pieza que ya recibio de el o, si aun no recibe ninguna,
     * la que ganaria con su primera compra. null si el negocio no regala nada.
     *
     * @return array{pieza: IslandElement, recibida: bool}|null
     */
    public function forClient(Business $business, User $client): ?array
    {
        $received = UserIslandElement::query()
            ->with('element')
            ->where('usuario_id', $client->id)
            ->where('negocio_id', $business->id)
            ->oldest('id')
            ->first();

        if ($received?->element !== null) {
            return ['pieza' => $received->element, 'recibida' => true];
        }

        $piece = $business->estado ? $business->giftPiece : null;

        return $piece !== null && $piece->estado && $piece->es_regalo ? ['pieza' => $piece, 'recibida' => false] : null;
    }

    public function hasGiftFrom(int $clientId, int $businessId): bool
    {
        return UserIslandElement::query()->where('usuario_id', $clientId)->where('negocio_id', $businessId)->exists();
    }

    /**
     * Clientes que ya ganaron puntos en el negocio (con un QR) y todavia no tienen un regalo suyo.
     *
     * @return Builder<User>
     */
    private function pendingClients(int $businessId): Builder
    {
        return User::query()
            ->whereNull('eliminada_en')
            ->whereHas('role', fn (Builder $role) => $role->where('nombre', 'CLIENTE'))
            ->whereIn('id', DB::table('movimientos_puntos')->select('usuario_id')->where('negocio_id', $businessId)->where('tipo', 'GANANCIA'))
            ->whereNotIn('id', DB::table('usuario_elementos')->select('usuario_id')->where('negocio_id', $businessId));
    }

    /**
     * Piezas que este negocio no puede elegir: las que hoy regala otro negocio y las que algun cliente ya recibio
     * de otro negocio (uno que despues se dio de baja): ese cliente la conserva y sigue siendo solo suya.
     *
     * @return BaseCollection<int, int>
     */
    private function takenByOthers(int $businessId): BaseCollection
    {
        $assigned = Business::query()
            ->whereNotNull('elemento_regalo_id')
            ->where('id', '!=', $businessId)
            ->pluck('elemento_regalo_id');

        $given = UserIslandElement::query()
            ->whereIn('elemento_id', IslandElement::query()->select('id')->where('es_regalo', true))
            ->where(fn (Builder $origin) => $origin->whereNull('negocio_id')->orWhere('negocio_id', '!=', $businessId))
            ->distinct()
            ->pluck('elemento_id');

        return $assigned->merge($given)->map(fn ($id): int => (int) $id)->unique()->values();
    }

    /** Entrega la pieza al cliente. false si ya la tenia. */
    private function give(int $clientId, int $elementId, int $businessId): bool
    {
        return UserIslandElement::query()->firstOrCreate(
            ['usuario_id' => $clientId, 'elemento_id' => $elementId],
            ['negocio_id' => $businessId, 'fecha_desbloqueo' => now()],
        )->wasRecentlyCreated;
    }

    /**
     * El aviso sale cuando la entrega ya quedo guardada; si falla, la pieza se queda entregada igual.
     *
     * @param  iterable<int, User>  $clients
     */
    private function notifyAfterCommit(iterable $clients, IslandElement $element, Business $business, bool $onPurchase): void
    {
        DB::afterCommit(function () use ($clients, $element, $business, $onPurchase): void {
            rescue(fn () => Notification::send($clients, new GiftPieceEarned($element, $business, $onPurchase)));
        });
    }
}
