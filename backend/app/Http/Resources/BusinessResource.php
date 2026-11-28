<?php

namespace App\Http\Resources;

use App\Support\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'direccion' => $this->direccion,
            'telefono' => $this->telefono,
            'correo' => $this->correo,
            'logo_url' => MediaStorage::url($this->logo),
            'portada_url' => MediaStorage::url($this->portada),
            'enlaces' => $this->enlaces ?? [],
            'estado' => $this->estado,
            // ACTIVO, SUSPENDIDO (se puede reactivar) o BAJA (definitiva).
            'situacion' => $this->resource->situation(),
            'fecha_baja' => $this->fecha_baja,
            'motivo_baja' => $this->motivo_baja,
            'fecha_registro' => $this->fecha_registro,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
