<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dispositivos desde los que cada cuenta ya inicio sesion, para avisarle por correo cuando entra desde uno nuevo
// (App\Services\SecurityNoticeService). Solo se guarda una huella del navegador (SHA-256 del User-Agent sin numeros
// de version): ni la IP ni el texto del navegador.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositivos_sesion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->char('huella', 64);
            $table->timestamp('primer_uso')->useCurrent();
            $table->timestamp('ultimo_uso')->useCurrent();
            $table->unique(['usuario_id', 'huella']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos_sesion');
    }
};
