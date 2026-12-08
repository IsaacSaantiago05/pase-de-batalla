<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Quien genero cada QR. Antes solo se sabia en los QR de una venta (ventas.creado_por); los QR por cantidad
// libre del administrador general no dejaban registro de quien los creo. El canje copia este valor a
// movimientos_puntos.otorgado_por.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('codigos_qr', function (Blueprint $table) {
            $table->foreignId('creado_por')->nullable()->after('venta_id')->constrained('usuarios')->nullOnDelete();
        });

        // Los QR que ya existian y vienen de una venta toman al creador de esa venta.
        DB::table('codigos_qr')
            ->whereNotNull('venta_id')
            ->whereNull('creado_por')
            ->update([
                'creado_por' => DB::table('ventas')->select('creado_por')->whereColumn('ventas.id', 'codigos_qr.venta_id')->limit(1),
            ]);
    }

    public function down(): void
    {
        Schema::table('codigos_qr', function (Blueprint $table) {
            $table->dropConstrainedForeignId('creado_por');
        });
    }
};
