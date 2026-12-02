<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminGeneralSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::query()->where('nombre', 'ADMINISTRADOR_GENERAL')->first();

        if (! $role) {
            return;
        }

        $admin = User::query()->updateOrCreate(
            ['correo' => 'admin@pasedebatalla.local'],
            [
                'nombre' => 'Admin General Dev',
                'password' => 'AdminDev1234',
                'rol_id' => $role->id,
                'negocio_id' => null,
                'estado' => true,
                'fecha_registro' => now(),
            ],
        );

        // Las cuentas del panel no pasan por el codigo de verificacion (es de las cuentas de cliente).
        if (! $admin->hasVerifiedEmail()) {
            $admin->markEmailAsVerified();
        }
    }
}
