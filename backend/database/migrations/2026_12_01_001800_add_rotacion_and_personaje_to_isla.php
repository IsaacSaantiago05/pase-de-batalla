<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// La isla pasa a ser 3D con casillas: cada pieza colocada guarda hacia donde mira (rotacion, en cuartos de
// vuelta) y el catalogo suma la categoria PERSONAJE (personas y criaturas que se ponen en la isla).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elementos_isla', function (Blueprint $table) {
            $table->enum('categoria', ['ESTRUCTURA', 'DECORACION', 'MASCOTA', 'TERRENO', 'PERSONAJE'])->change();
        });

        Schema::table('configuracion_isla', function (Blueprint $table) {
            $table->unsignedTinyInteger('rotacion')->default(0)->after('posicion_z');
        });
    }

    public function down(): void
    {
        Schema::table('configuracion_isla', function (Blueprint $table) {
            $table->dropColumn('rotacion');
        });

        // Sin la categoria PERSONAJE, esas piezas quedan como decoracion.
        DB::table('elementos_isla')->where('categoria', 'PERSONAJE')->update(['categoria' => 'DECORACION']);

        Schema::table('elementos_isla', function (Blueprint $table) {
            $table->enum('categoria', ['ESTRUCTURA', 'DECORACION', 'MASCOTA', 'TERRENO'])->change();
        });
    }
};
