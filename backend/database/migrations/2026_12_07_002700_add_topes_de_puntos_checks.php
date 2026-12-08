<?php

use App\Support\PointLimits;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Topes de puntos tambien en la base: aunque el backend ya los valida (App\Support\PointLimits), un UPDATE
// directo, un seeder o un error de codigo no puede guardar un producto ni un QR fuera de 1..PRODUCT_MAX.
// El tope de 150 por negocio depende de quien guarda el producto, asi que solo puede vivir en el backend.
return new class extends Migration
{
    private const CHECKS = [
        'productos' => 'chk_productos_puntos',
        'codigos_qr' => 'chk_codigos_qr_puntos',
    ];

    public function up(): void
    {
        if (! $this->supportsChecks()) {
            return;
        }

        $max = PointLimits::PRODUCT_MAX;

        foreach (self::CHECKS as $table => $name) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK (puntos BETWEEN 1 AND {$max})");
        }
    }

    public function down(): void
    {
        if (! $this->supportsChecks()) {
            return;
        }

        foreach (self::CHECKS as $table => $name) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
        }
    }

    // MySQL 8.0.16+ y MariaDB 10.2+ aplican los CHECK; SQLite no permite agregarlos a una tabla existente.
    private function supportsChecks(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
