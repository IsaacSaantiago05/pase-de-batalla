<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Suspender y dar de baja negocios.
// - negocios.estado sigue igual: true = activo, false = suspendido o dado de baja.
//   Un negocio dado de baja es el que ademas tiene fecha_baja.
// - ventas.creado_por pasa a ser opcional: al dar de baja un negocio se borran las cuentas de sus
//   administradores y sus ventas se conservan sin autor.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('negocios', function (Blueprint $table) {
            $table->timestamp('fecha_baja')->nullable()->after('estado');
            $table->string('motivo_baja', 255)->nullable()->after('fecha_baja');
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropForeign(['creado_por']);
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->unsignedBigInteger('creado_por')->nullable()->change();
            $table->foreign('creado_por')->references('id')->on('usuarios')->nullOnDelete();
        });
    }

    /**
     * Al revertir:
     * - Los negocios dados de baja pierden su marca y quedan como suspendidos (sus administradores ya no existen).
     * - ventas.creado_por vuelve a ser obligatorio solo si ninguna venta quedo sin autor. Si ya se borro a
     *   algun administrador, esas ventas no tienen a quien asignarse: la columna se queda opcional y solo
     *   se quita el "poner en null al borrar".
     */
    public function down(): void
    {
        $hasOrphanSales = DB::table('ventas')->whereNull('creado_por')->exists();

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropForeign(['creado_por']);
        });

        Schema::table('ventas', function (Blueprint $table) use ($hasOrphanSales) {
            if (! $hasOrphanSales) {
                $table->unsignedBigInteger('creado_por')->nullable(false)->change();
            }

            $table->foreign('creado_por')->references('id')->on('usuarios');
        });

        Schema::table('negocios', function (Blueprint $table) {
            $table->dropColumn(['fecha_baja', 'motivo_baja']);
        });
    }
};
