<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Por que se cancelo un canje. Lo escribe (si quiere) el administrador al cancelarlo, o lo pone el sistema
// cuando el negocio se suspende o se da de baja. El cliente lo ve en el aviso y en "Mis canjes".
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canjes', function (Blueprint $table) {
            $table->string('motivo_cancelacion', 255)->nullable()->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('canjes', function (Blueprint $table) {
            $table->dropColumn('motivo_cancelacion');
        });
    }
};
