<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Piezas de la isla que regalan los negocios: no se desbloquean por nivel, sino que el cliente las recibe la primera
// vez que gana puntos en el negocio que las regala.
// - elementos_isla.es_regalo: la pieza es de regalo (las mascotas de IslandElementSeeder::REGALOS).
// - negocios.elemento_regalo_id: la pieza que regala el negocio. Es unica: cada pieza es de un solo negocio.
// - usuario_elementos.negocio_id: de que negocio vino la pieza del cliente (null en las que se ganan por nivel).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elementos_isla', function (Blueprint $table) {
            $table->boolean('es_regalo')->default(false)->after('nivel_requerido');
        });

        Schema::table('negocios', function (Blueprint $table) {
            $table->foreignId('elemento_regalo_id')->nullable()->unique()->after('enlaces')->constrained('elementos_isla')->nullOnDelete();
        });

        Schema::table('usuario_elementos', function (Blueprint $table) {
            $table->foreignId('negocio_id')->nullable()->after('elemento_id')->constrained('negocios')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Sin piezas de regalo: se quitan de las islas y de los inventarios, y despues del catalogo. Tambien los
        // avisos de "ganaste una pieza", que ya no llevarian a nada.
        $gifts = DB::table('elementos_isla')->where('es_regalo', true)->pluck('id');

        DB::table('configuracion_isla')->whereIn('elemento_id', $gifts)->delete();
        DB::table('usuario_elementos')->whereIn('elemento_id', $gifts)->delete();
        DB::table('notifications')->where('type', 'App\\Notifications\\GiftPieceEarned')->delete();

        Schema::table('usuario_elementos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('negocio_id');
        });

        // Primero la llave foranea y despues el indice unico: en MySQL la llave usa ese indice y no deja borrarlo antes.
        Schema::table('negocios', function (Blueprint $table) {
            $table->dropForeign(['elemento_regalo_id']);
            $table->dropUnique(['elemento_regalo_id']);
            $table->dropColumn('elemento_regalo_id');
        });

        DB::table('elementos_isla')->whereIn('id', $gifts)->delete();

        Schema::table('elementos_isla', function (Blueprint $table) {
            $table->dropColumn('es_regalo');
        });
    }
};
