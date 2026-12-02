<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Constancia de que cada cuenta acepto los Terminos y Condiciones y el Aviso de Privacidad: que version y cuando.
// Una fila por cuenta y version; si los documentos cambian y la cuenta vuelve a aceptar, se agrega otra fila.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aceptaciones_legales', function (Blueprint $table) {
            $table->id();
            // Al borrar la cuenta se borran sus aceptaciones (por ejemplo, los administradores de un negocio dado de baja).
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            // Version de los documentos: la fecha de su ultima actualizacion (AAAA-MM-DD).
            $table->string('version', 10);
            $table->timestamp('aceptado_en')->useCurrent();
            $table->unique(['usuario_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aceptaciones_legales');
    }
};
