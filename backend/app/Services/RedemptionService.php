<?php

namespace App\Services;

use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\User;
use App\Notifications\RewardRedeemed;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

class RedemptionService
{
    // Canjes que el negocio todavia no entrega: son los que se cancelan si el negocio se suspende o se da de baja.
    public const UNDELIVERED = ['PENDIENTE', 'CONFIRMADO'];

    // Mensaje para el cliente cuando la recompensa es de un negocio que ya no esta activo.
    public const UNAVAILABLE_MESSAGE = 'Esta recompensa ya no está disponible.';

    public function __construct(private readonly PointsService $pointsService)
    {
    }

    public function create(User $client, int $rewardId): Redemption
    {
        $redemption = $this->register($client, $rewardId);

        // El canje ya quedo guardado: si el aviso falla, se registra el error pero el canje sigue siendo valido.
        rescue(fn () => $this->notifyBusinessAdministrators($redemption));

        return $redemption;
    }

    /**
     * Avisa solo a los administradores activos del negocio dueño de la recompensa canjeada.
     */
    private function notifyBusinessAdministrators(Redemption $redemption): void
    {
        $businessId = $redemption->reward?->negocio_id;

        if ($businessId === null) {
            return;
        }

        $administrators = User::query()
            ->where('negocio_id', $businessId)
            ->where('estado', true)
            ->whereHas('role', fn ($role) => $role->where('nombre', 'ADMINISTRADOR_NEGOCIO'))
            ->get();

        Notification::send($administrators, new RewardRedeemed($redemption));
    }

    private function register(User $client, int $rewardId): Redemption
    {
        return DB::transaction(function () use ($client, $rewardId) {
            // El negocio se bloquea primero, igual que al suspenderlo: asi un canje y una suspension nunca
            // se cruzan (el canje entra antes y la suspension lo cancela, o entra despues y se rechaza).
            $businessId = Reward::query()->whereKey($rewardId)->value('negocio_id');
            $business = $businessId === null ? null : Business::query()->lockForUpdate()->find($businessId);

            $lockedClient = User::query()->lockForUpdate()->findOrFail($client->id);
            $reward = Reward::query()->lockForUpdate()->find($rewardId);

            if ($reward === null) {
                throw new ModelNotFoundException('La recompensa no existe.');
            }

            // Las recompensas de un negocio suspendido o dado de baja no se pueden canjear.
            if ($business === null || ! $business->estado) {
                throw new RuntimeException(self::UNAVAILABLE_MESSAGE);
            }

            if (! $reward->estado) {
                throw new RuntimeException('La recompensa no está activa.');
            }

            if ($reward->cantidad_disponible < 1) {
                throw new RuntimeException('La recompensa no tiene stock disponible.');
            }

            $balance = $this->pointsService->getUserBalance($lockedClient);
            if ($balance < $reward->puntos_requeridos) {
                throw new RuntimeException('No tienes puntos suficientes para canjear esta recompensa.');
            }

            $reward->decrement('cantidad_disponible', 1);

            $redemption = Redemption::query()->create([
                'usuario_id' => $lockedClient->id,
                'recompensa_id' => $reward->id,
                'puntos_utilizados' => $reward->puntos_requeridos,
                'estado' => 'PENDIENTE',
                'fecha' => now(),
            ]);

            PointMovement::query()->create([
                'usuario_id' => $lockedClient->id,
                'negocio_id' => $reward->negocio_id,
                'qr_id' => null,
                'cantidad' => -1 * (int) $reward->puntos_requeridos,
                'tipo' => 'CANJE',
                'fecha' => now(),
            ]);

            return $redemption->load(['reward', 'user']);
        });
    }

    public function updateStatus(User $actor, int $redemptionId, string $newStatus): Redemption
    {
        return DB::transaction(function () use ($actor, $redemptionId, $newStatus) {
            $redemption = Redemption::query()
                ->with('reward')
                ->lockForUpdate()
                ->find($redemptionId);

            if ($redemption === null) {
                throw new ModelNotFoundException('El canje no existe.');
            }

            if ($redemption->reward === null) {
                throw new RuntimeException('El canje no tiene recompensa asociada.');
            }

            if ($actor->hasRole('ADMINISTRADOR_NEGOCIO') && $actor->negocio_id !== $redemption->reward->negocio_id) {
                throw new AuthorizationException('No puedes gestionar canjes de otro negocio.');
            }

            if ($redemption->estado === $newStatus) {
                return $redemption->load(['reward', 'user']);
            }

            if (! $this->isValidTransition($redemption->estado, $newStatus)) {
                throw new RuntimeException('Transición de estado no permitida.');
            }

            if ($newStatus === 'CANCELADO') {
                $this->cancelAndRefund($redemption);
            } else {
                $redemption->update([
                    'estado' => $newStatus,
                ]);
            }

            return $redemption->fresh()->load(['reward', 'user']);
        });
    }

    /**
     * Cancela los canjes sin entregar de las recompensas de un negocio y devuelve los puntos a cada cliente.
     * Se usa al suspender o dar de baja el negocio; `$cause` completa el motivo ("se suspendió").
     *
     * @return array{canjes: int, puntos: int, clientes: int}
     */
    public function cancelUndeliveredForBusiness(Business $business, string $cause): array
    {
        return DB::transaction(function () use ($business, $cause) {
            $redemptions = Redemption::query()
                ->with('reward')
                ->whereIn('estado', self::UNDELIVERED)
                ->whereHas('reward', fn ($reward) => $reward->where('negocio_id', $business->id))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($redemptions as $redemption) {
                // Los nombres se recortan para que el motivo siempre quepa en su columna (255).
                $this->cancelAndRefund($redemption, sprintf(
                    'Devolución: canje de «%s» cancelado porque %s %s',
                    Str::limit((string) $redemption->reward?->nombre, 80),
                    Str::limit($business->nombre, 80),
                    $cause,
                ));
            }

            return [
                'canjes' => $redemptions->count(),
                'puntos' => (int) $redemptions->sum('puntos_utilizados'),
                'clientes' => $redemptions->pluck('usuario_id')->unique()->count(),
            ];
        });
    }

    /**
     * Cancela un canje sin entregar: repone la existencia y devuelve los puntos.
     * La devolucion es un AJUSTE sin `otorgado_por`: repone el saldo pero no cuenta como puntos ganados.
     */
    private function cancelAndRefund(Redemption $redemption, ?string $reason = null): void
    {
        $redemption->update([
            'estado' => 'CANCELADO',
        ]);

        $lockedReward = Reward::query()->lockForUpdate()->findOrFail($redemption->recompensa_id);
        $lockedClient = User::query()->lockForUpdate()->findOrFail($redemption->usuario_id);

        $lockedReward->increment('cantidad_disponible', 1);

        PointMovement::query()->create([
            'usuario_id' => $lockedClient->id,
            'negocio_id' => $lockedReward->negocio_id,
            'qr_id' => null,
            'cantidad' => (int) $redemption->puntos_utilizados,
            'tipo' => 'AJUSTE',
            'motivo' => $reason,
            'fecha' => now(),
        ]);
    }

    private function isValidTransition(string $currentStatus, string $nextStatus): bool
    {
        $map = [
            'PENDIENTE' => ['CONFIRMADO', 'COMPLETADO', 'CANCELADO'],
            'CONFIRMADO' => ['COMPLETADO', 'CANCELADO'],
            'COMPLETADO' => [],
            'CANCELADO' => [],
        ];

        return in_array($nextStatus, $map[$currentStatus] ?? [], true);
    }
}
