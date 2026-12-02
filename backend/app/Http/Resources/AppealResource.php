<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una apelacion tal como la ve el administrador general: quien apela, de que, que escribio y en que quedo.
 */
class AppealResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // CUENTA (la cuenta de quien apela esta desactivada) o NEGOCIO (su negocio esta suspendido).
            'tipo' => $this->tipo,
            // PENDIENTE, ACEPTADA o RECHAZADA.
            'estado' => $this->estado,
            'mensaje' => $this->mensaje,
            'respuesta' => $this->respuesta,
            'fecha' => $this->created_at,
            'resuelta_en' => $this->resuelta_en,
            // Null en una pendiente, y tambien en la que se dio por aceptada al reactivar desde el panel.
            'resuelta_por' => $this->resolver?->nombre,
            'usuario' => $this->user === null ? null : [
                'id' => $this->user->id,
                'nombre' => $this->user->nombre,
                'correo' => $this->user->correo,
                'rol' => $this->user->role?->nombre,
            ],
            'negocio' => $this->business === null ? null : [
                'id' => $this->business->id,
                'nombre' => $this->business->nombre,
                'situacion' => $this->business->situation(),
            ],
        ];
    }
}
