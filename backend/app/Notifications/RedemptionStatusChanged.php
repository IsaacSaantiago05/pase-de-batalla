<?php

namespace App\Notifications;

use App\Models\Redemption;
use Illuminate\Notifications\Notification;

/**
 * Aviso para el cliente: su canje fue confirmado, entregado o cancelado.
 * Se guarda en la base (tabla `notifications`) y la app lo muestra en la campana.
 */
class RedemptionStatusChanged extends Notification
{
    public const CONFIRMED = 'CANJE_CONFIRMADO';

    public const DELIVERED = 'CANJE_ENTREGADO';

    public const CANCELLED = 'CANJE_CANCELADO';

    /**
     * @param  bool  $businessUnavailable  El canje se cancelo porque el negocio se suspendio o se dio de baja.
     */
    public function __construct(
        private readonly Redemption $redemption,
        private readonly bool $businessUnavailable = false,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Contenido que se guarda: lo necesario para mostrar el aviso sin volver a consultar el canje.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $reward = $this->redemption->reward;
        $rewardName = $reward?->nombre ?? 'tu recompensa';
        $businessName = $reward?->business?->nombre ?? 'El negocio';
        $points = (int) $this->redemption->puntos_utilizados;
        $reason = $this->redemption->motivo_cancelacion;

        [$type, $title, $message] = match ($this->redemption->estado) {
            'CONFIRMADO' => [
                self::CONFIRMED,
                'Canje confirmado',
                sprintf('%s confirmó tu canje de «%s». Ya puedes pasar a recoger tu recompensa; muestra tu canje en el negocio.', $businessName, $rewardName),
            ],
            'COMPLETADO' => [
                self::DELIVERED,
                'Recompensa entregada',
                sprintf('Recibiste «%s» de %s. ¡Disfrútala!', $rewardName, $businessName),
            ],
            default => [
                self::CANCELLED,
                'Canje cancelado',
                $this->cancelledMessage($businessName, $rewardName, $points, $reason),
            ],
        };

        return [
            'tipo' => $type,
            'titulo' => $title,
            'mensaje' => $message,
            'canje_id' => $this->redemption->id,
            'recompensa_id' => $this->redemption->recompensa_id,
            'recompensa_nombre' => $rewardName,
            'negocio_id' => $reward?->negocio_id,
            'negocio_nombre' => $businessName,
            // Al cancelar son los puntos devueltos; en los otros casos, los que costo el canje.
            'puntos' => $points,
            'motivo' => $type === self::CANCELLED ? $reason : null,
        ];
    }

    /**
     * Los puntos vuelven en el momento de cancelar: por eso dice "Te devolvimos" y no "se devolveran".
     */
    private function cancelledMessage(string $businessName, string $rewardName, int $points, ?string $reason): string
    {
        $refund = 'Te devolvimos '.($points === 1 ? '1 punto' : number_format($points).' puntos').'.';

        if ($this->businessUnavailable) {
            return sprintf('Tu canje de «%s» se canceló porque %s ya no está disponible. %s', $rewardName, $businessName, $refund);
        }

        $message = sprintf('%s canceló tu canje de «%s». %s', $businessName, $rewardName, $refund);

        if ($reason === null || $reason === '') {
            return $message;
        }

        // El motivo lo escribio el administrador: se cierra con punto si no trae signo final.
        return $message.' Motivo: '.$reason.(preg_match('/[.!?…]$/u', $reason) === 1 ? '' : '.');
    }
}
