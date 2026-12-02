<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cuentas de cliente eliminadas por su dueño desde la app.
// La fila de `usuarios` no se borra: de ella cuelgan los movimientos de puntos y los canjes, que se conservan
// para que el historial y las estadisticas de los negocios no cambien. Se le quitan los datos personales
// (nombre, correo, contraseña, foto) y `eliminada_en` guarda cuando: con fecha, la cuenta ya no existe para nadie.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->timestamp('eliminada_en')->nullable()->after('estado');
        });
    }

    /**
     * Quita la columna. Las cuentas que ya se eliminaron se quedan sin datos personales: eso no se puede deshacer.
     */
    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('eliminada_en');
        });
    }
};
