<?php

namespace App\Http\Resources\Points;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PointMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'usuario_id' => $this->usuario_id,
            // Nombre del cliente: solo en el historial que consultan los administradores.
            'usuario_nombre' => $this->whenLoaded('user', fn () => $this->user?->nombre),
            'negocio_id' => $this->negocio_id,
            'negocio_nombre' => $this->whenLoaded('business', fn () => $this->business?->nombre),
            'qr_id' => $this->qr_id,
            'venta_id' => $this->venta_id,
            'otorgado_por' => $this->otorgado_por,
            // Nombre de quien hizo el ajuste: solo en la lista de ajustes del administrador general.
            'otorgado_por_nombre' => $this->whenLoaded('grantedBy', fn () => $this->grantedBy?->nombre),
            'cantidad' => $this->cantidad,
            'tipo' => $this->tipo,
            'motivo' => $this->motivo,
            'fecha' => $this->fecha,
            'created_at' => $this->created_at,
        ];
    }
}
