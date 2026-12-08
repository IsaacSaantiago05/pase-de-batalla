<?php

namespace Tests\Feature\Security;

use App\Models\Business;
use App\Models\Product;
use App\Models\QrCode;
use App\Support\PointLimits;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Los topes de puntos tambien los aplica la base (CHECK), no solo el backend: ni un UPDATE directo puede
 * dejar un producto o un QR fuera de 1..PRODUCT_MAX.
 */
class PointLimitsDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Los CHECK de puntos solo se crean en MySQL o MariaDB.');
        }

        $this->business = Business::query()->create([
            'nombre' => 'Negocio Topes',
            'estado' => true,
            'fecha_registro' => now(),
        ]);
    }

    public function test_product_points_within_the_limit_are_stored(): void
    {
        $product = Product::query()->create([
            'negocio_id' => $this->business->id,
            'nombre' => 'Producto al tope',
            'puntos' => PointLimits::PRODUCT_MAX,
            'estado' => true,
        ]);

        $this->assertSame(PointLimits::PRODUCT_MAX, $product->fresh()->puntos);
    }

    public function test_database_rejects_product_points_above_the_limit(): void
    {
        $product = Product::query()->create([
            'negocio_id' => $this->business->id,
            'nombre' => 'Producto',
            'puntos' => 10,
            'estado' => true,
        ]);

        $this->expectException(QueryException::class);

        DB::table('productos')->where('id', $product->id)->update(['puntos' => PointLimits::PRODUCT_MAX + 1]);
    }

    public function test_database_rejects_product_with_zero_points(): void
    {
        $this->expectException(QueryException::class);

        DB::table('productos')->insert([
            'negocio_id' => $this->business->id,
            'nombre' => 'Producto sin puntos',
            'puntos' => 0,
            'estado' => true,
        ]);
    }

    public function test_database_rejects_qr_points_above_the_limit(): void
    {
        $this->expectException(QueryException::class);

        QrCode::query()->create([
            'negocio_id' => $this->business->id,
            'token' => 'TOKEN-TOPE-EXCEDIDO',
            'puntos' => PointLimits::PRODUCT_MAX + 1,
            'estado' => 'ACTIVO',
            'fecha_creacion' => now(),
        ]);
    }
}
