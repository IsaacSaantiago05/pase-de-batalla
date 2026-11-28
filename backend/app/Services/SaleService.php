<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Support\PointLimits;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SaleService
{
    public function __construct(private readonly QrService $qrService)
    {
    }

    public function listForActor(User $actor, ?int $businessId, int $perPage = 20): LengthAwarePaginator
    {
        $query = Sale::query()->with(['items', 'qrCode'])->orderByDesc('id');

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            $query->where('negocio_id', $actor->negocio_id);
        } elseif ($businessId !== null) {
            $query->where('negocio_id', $businessId);
        }

        return $query->paginate($perPage);
    }

    /**
     * Registra la venta con una copia fija de cada producto y genera su QR de un solo uso.
     *
     * @param  array<int, array{producto_id: int, cantidad: int}>  $items
     */
    public function create(User $actor, array $items): Sale
    {
        if ($actor->negocio_id === null) {
            throw new RuntimeException('El administrador no tiene negocio asignado.');
        }

        // Un negocio suspendido o dado de baja no registra ventas.
        $blocked = $actor->business?->operationBlockedMessage();
        if ($blocked !== null) {
            throw new RuntimeException($blocked);
        }

        $quantities = [];
        foreach ($items as $item) {
            $productId = (int) $item['producto_id'];
            $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $item['cantidad'];
        }

        return DB::transaction(function () use ($actor, $quantities) {
            $products = Product::query()
                ->whereIn('id', array_keys($quantities))
                ->where('negocio_id', $actor->negocio_id)
                ->where('estado', true)
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($quantities)) {
                throw new RuntimeException('Hay productos inactivos o que no pertenecen a tu negocio.');
            }

            $points = 0;
            $rows = [];

            foreach ($quantities as $productId => $quantity) {
                $product = $products[$productId];
                $subtotalPoints = $product->puntos * $quantity;
                $points += $subtotalPoints;

                $rows[] = [
                    'producto_id' => $product->id,
                    'nombre' => $product->nombre,
                    'puntos_unitarios' => $product->puntos,
                    'cantidad' => $quantity,
                    'puntos_subtotal' => $subtotalPoints,
                ];
            }

            // Tope por venta: sin el, 100 unidades de un producto darian miles de puntos en un solo QR.
            // Una sola unidad de un producto siempre se puede vender, aunque el administrador general le haya puesto mas puntos.
            $singleUnit = count($rows) === 1 && $rows[0]['cantidad'] === 1;
            if ($points > PointLimits::SALE_MAX && ! $singleUnit) {
                throw new RuntimeException('Una venta no puede dar más de '.number_format(PointLimits::SALE_MAX).' puntos (esta suma '.number_format($points).'). Divide la compra en varias ventas.');
            }

            $sale = Sale::query()->create([
                'negocio_id' => $actor->negocio_id,
                'creado_por' => $actor->id,
                'puntos_total' => $points,
            ]);

            $sale->items()->createMany($rows);
            $this->qrService->generate($actor, $points, null, $sale->id);

            return $sale->load(['items', 'qrCode']);
        });
    }
}
