<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Segundo factor (codigos de una app de autenticacion) obligatorio para las cuentas del panel.
// Ver App\Services\TwoFactorService.
return new class extends Migration
{
    private const PANEL_ROLES = ['ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL'];

    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            // Clave compartida con la app de autenticacion, cifrada con APP_KEY. Existe desde que se empieza a
            // configurar; el segundo factor esta activo solo cuando `dos_factores_activado_en` tiene fecha.
            $table->text('dos_factores_secreto')->nullable();
            $table->timestamp('dos_factores_activado_en')->nullable();
            // Huellas (bcrypt) de los codigos de respaldo que aun no se usan.
            $table->text('dos_factores_codigos_respaldo')->nullable();
            // Ultimo paso de tiempo (30 s) cuyo codigo se acepto: ese codigo no vuelve a servir.
            $table->unsignedBigInteger('dos_factores_ultimo_paso')->nullable();
        });

        // Las sesiones del panel abiertas hasta hoy se iniciaron solo con la contraseña: se cierran para que la
        // proxima vez cada cuenta configure el segundo factor (o escriba su codigo).
        $panelUsers = DB::table('usuarios')
            ->join('roles', 'roles.id', '=', 'usuarios.rol_id')
            ->whereIn('roles.nombre', self::PANEL_ROLES)
            ->pluck('usuarios.id');

        DB::table('personal_access_tokens')
            ->where('tokenable_type', 'App\\Models\\User')
            ->whereIn('tokenable_id', $panelUsers)
            ->delete();
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropColumn(['dos_factores_secreto', 'dos_factores_activado_en', 'dos_factores_codigos_respaldo', 'dos_factores_ultimo_paso']);
        });
    }
};
