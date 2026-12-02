<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdministratorService
{
    public function createAdministrator(array $payload): User
    {
        $role = Role::query()->where('nombre', $payload['rol'])->firstOrFail();

        if ($payload['rol'] === 'ADMINISTRADOR_NEGOCIO' && empty($payload['negocio_id'])) {
            throw new InvalidArgumentException('Debes asignar un negocio para administrador de negocio.');
        }

        if ($payload['rol'] === 'ADMINISTRADOR_GENERAL') {
            $payload['negocio_id'] = null;
        }

        // A un negocio dado de baja ya no se le crean cuentas.
        if (Business::isRetiredId($payload['negocio_id'] ?? null)) {
            throw new InvalidArgumentException(Business::RETIRED_MESSAGE);
        }

        return DB::transaction(function () use ($payload, $role) {
            $administrator = User::query()->create([
                'nombre' => $payload['nombre'],
                'correo' => $payload['correo'],
                'password' => $payload['password'],
                'rol_id' => $role->id,
                'negocio_id' => $payload['negocio_id'] ?? null,
                'estado' => $payload['estado'] ?? true,
                'fecha_registro' => now(),
            ]);

            // La verificacion del correo con codigo es de las cuentas de cliente; las del panel las crea el
            // administrador general con un correo que el ya conoce, y nacen verificadas.
            $administrator->markEmailAsVerified();

            return $administrator;
        });
    }
}
