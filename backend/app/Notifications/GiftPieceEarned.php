<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\IslandElement;
use Illuminate\Notifications\Notification;

/**
 * Aviso para el cliente: un negocio le regalo una pieza para su isla.
 * Se guarda en la base (tabla `notifications`) y la app lo muestra en la campana.
 */
class GiftPieceEarned extends Notification
{
    public const TYPE = 'PIEZA_REGALO';

    /**
     * @param  bool  $onPurchase  true: la gano al comprar; false: ya era cliente cuando el negocio eligio su pieza.
     */
    public function __construct(
        private readonly IslandElement $element,
        private readonly Business $business,
        private readonly bool $onPurchase,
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
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => self::TYPE,
            'titulo' => 'Ganaste una pieza para tu isla',
            'mensaje' => sprintf(
                $this->onPurchase
                    ? '%s te regaló «%s» por tu compra. Ya puedes ponerla en tu isla.'
                    : '%s te regaló «%s» por ser su cliente. Ya puedes ponerla en tu isla.',
                $this->business->nombre,
                $this->element->nombre,
            ),
            'elemento_id' => $this->element->id,
            'elemento_nombre' => $this->element->nombre,
            'negocio_id' => $this->business->id,
            'negocio_nombre' => $this->business->nombre,
        ];
    }
}
