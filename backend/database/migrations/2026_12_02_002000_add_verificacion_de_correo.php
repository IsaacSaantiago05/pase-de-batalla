<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Verificacion del correo de las cuentas de cliente con un codigo de 6 digitos.
// - usuarios.correo_verificado_en: cuando la cuenta demostro que el correo es suyo (null = sin verificar).
// - codigos_verificacion_correo: el codigo vigente de cada cuenta (uno a la vez), guardado como hash.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->timestamp('correo_verificado_en')->nullable()->after('correo');
        });

        // Las cuentas que ya existian se dan por verificadas: se crearon antes de pedir el codigo, y bloquearles
        // los canjes de un dia para otro seria castigarlas por una regla que no existia.
        DB::table('usuarios')->update(['correo_verificado_en' => now()]);

        Schema::create('codigos_verificacion_correo', function (Blueprint $table) {
            $table->id();
            // Un codigo por cuenta: pedir otro reemplaza al anterior. Se borra con la cuenta.
            $table->foreignId('usuario_id')->unique()->constrained('usuarios')->cascadeOnDelete();
            // Correo al que se envio: el codigo solo verifica ese correo, no uno que se cambie despues.
            $table->string('correo', 150);
            // Hash del codigo (como las contrasenas); el original solo viaja en el correo.
            $table->string('codigo');
            // Intentos fallidos con este codigo. Al llegar al tope hay que pedir otro.
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->dateTime('enviado_en');
            $table->dateTime('expira_en');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codigos_verificacion_correo');

        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('correo_verificado_en');
        });
    }
};
