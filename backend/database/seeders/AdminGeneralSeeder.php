<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminGeneralSeeder extends Seeder
{
    /** Contrasena de la cuenta de desarrollo; nunca se usa en produccion. */
    private const DEV_PASSWORD = 'AdminDev1234';

    public function run(): void
    {
        $role = Role::query()->where('nombre', 'ADMINISTRADOR_GENERAL')->first();

        if (! $role) {
            return;
        }

        $correo = (string) config('app.admin_general.correo');
        $password = config('app.admin_general.password');

        if (app()->isProduction()) {
            // En produccion no hay contrasena por defecto, y sembrar de nuevo no cambia la de una cuenta que ya existe.
            if (blank($password)) {
                $this->command?->warn('AdminGeneralSeeder: define ADMIN_GENERAL_PASSWORD para crear el administrador general en produccion.');

                return;
            }

            User::query()->firstOrCreate(['correo' => $correo], $this->attributes($role, $password, 'Administrador General'));

            return;
        }

        User::query()->updateOrCreate(['correo' => $correo], $this->attributes($role, $password ?: self::DEV_PASSWORD, 'Admin General Dev'));
    }

    /** @return array<string, mixed> */
    private function attributes(Role $role, string $password, string $nombre): array
    {
        return [
            'nombre' => $nombre,
            'password' => $password,
            'rol_id' => $role->id,
            'negocio_id' => null,
            'estado' => true,
            'fecha_registro' => now(),
        ];
    }
}
