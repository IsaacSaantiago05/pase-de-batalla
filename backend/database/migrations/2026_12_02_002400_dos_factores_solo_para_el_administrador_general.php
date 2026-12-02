<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// La verificacion en dos pasos queda solo para el administrador general (User::requiresTwoFactor). A los
// administradores de negocio se les borra la que tenian (clave y codigos de respaldo) y se cierran las sesiones que
// solo servian para configurarla; sus sesiones completas siguen abiertas.
return new class extends Migration
{
    private const SETUP_ABILITIES = '["dos-factores:configurar"]';

    public function up(): void
    {
        $businessAdmins = $this->businessAdminIds();

        DB::table('usuarios')->whereIn('id', $businessAdmins)->update([
            'dos_factores_secreto' => null,
            'dos_factores_activado_en' => null,
            'dos_factores_codigos_respaldo' => null,
            'dos_factores_ultimo_paso' => null,
        ]);

        DB::table('personal_access_tokens')
            ->where('tokenable_type', 'App\\Models\\User')
            ->whereIn('tokenable_id', $businessAdmins)
            ->where('abilities', self::SETUP_ABILITIES)
            ->delete();
    }

    // La clave borrada no se recupera. Al volver a exigirla, las sesiones de los administradores de negocio (abiertas
    // solo con la contraseña) se cierran, como hizo la migracion que la agrego: al entrar la configuran de nuevo.
    public function down(): void
    {
        DB::table('personal_access_tokens')
            ->where('tokenable_type', 'App\\Models\\User')
            ->whereIn('tokenable_id', $this->businessAdminIds())
            ->delete();
    }

    private function businessAdminIds(): Collection
    {
        return DB::table('usuarios')
            ->join('roles', 'roles.id', '=', 'usuarios.rol_id')
            ->where('roles.nombre', 'ADMINISTRADOR_NEGOCIO')
            ->pluck('usuarios.id');
    }
};
