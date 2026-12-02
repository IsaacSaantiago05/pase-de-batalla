<?php

namespace App\Http\Resources;

use App\Support\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'correo' => $this->correo,
            // Solo importa en las cuentas de cliente: sin verificar no pueden canjear recompensas.
            'correo_verificado' => $this->correo_verificado_en !== null,
            // La foto de perfil solo se entrega a su dueño: no sale en los listados que ven los administradores.
            'foto_url' => $this->when((bool) $request->user()?->is($this->resource), fn () => MediaStorage::url($this->foto)),
            'estado' => $this->estado,
            'fecha_registro' => $this->fecha_registro,
            'rol' => $this->role?->nombre,
            'rol_id' => $this->rol_id,
            'negocio_id' => $this->negocio_id,
            // Nombre del negocio de un administrador de negocio, en las respuestas que cargan la relacion (GET /users).
            'negocio' => $this->whenLoaded('business', fn () => $this->business?->nombre),
            // Solo en las cuentas que la usan, las de administrador general (con el rol cargado): si ya configuraron la
            // verificacion en dos pasos.
            'dos_factores_activo' => $this->when(
                $this->resource->relationLoaded('role') && $this->resource->requiresTwoFactor(),
                fn () => $this->resource->hasTwoFactorEnabled(),
            ),
            // Versiones de los Terminos y del Aviso de Privacidad que la cuenta ya acepto. Solo va en las respuestas
            // de la propia cuenta (registro, inicio de sesion, /auth/me y /auth/terms), que cargan la relacion.
            'terminos_aceptados' => $this->whenLoaded('legalAcceptances', fn () => $this->legalAcceptances->pluck('version')->values()->all()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
