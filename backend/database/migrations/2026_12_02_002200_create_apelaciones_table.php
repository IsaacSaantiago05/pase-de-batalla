<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Apelaciones: quien no puede entrar porque su cuenta fue desactivada, o porque su negocio fue suspendido, pide
// desde la pantalla de acceso que el administrador general lo revise (ver App\Services\AppealService).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apelaciones', function (Blueprint $table) {
            $table->id();
            // Quien apela. Se borra con la cuenta.
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            // CUENTA: la cuenta de quien apela esta desactivada. NEGOCIO: su negocio esta suspendido.
            $table->string('tipo', 20);
            // Solo en las de tipo NEGOCIO: el negocio suspendido.
            $table->foreignId('negocio_id')->nullable()->constrained('negocios')->cascadeOnDelete();
            $table->text('mensaje');
            // PENDIENTE, ACEPTADA o RECHAZADA.
            $table->string('estado', 20)->default('PENDIENTE');
            // Mientras siga la suspension de la que habla. Al reactivarse la cuenta o el negocio (por una apelacion
            // aceptada o desde el panel) pasa a false: una suspension posterior empieza sin apelaciones previas.
            $table->boolean('vigente')->default(true);
            // Lo que el administrador general le responde a quien apelo (opcional).
            $table->text('respuesta')->nullable();
            $table->foreignId('resuelta_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('resuelta_en')->nullable();
            $table->timestamps();

            $table->index('estado');
            $table->index(['usuario_id', 'vigente']);
            $table->index(['negocio_id', 'vigente']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apelaciones');
    }
};
