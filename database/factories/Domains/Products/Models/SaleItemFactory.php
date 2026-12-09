<?php

namespace Database\Factories\Domains\Products\Models;

use App\Domains\Products\Models\Product;
use App\Domains\Products\Models\Sale;
use App\Domains\Products\Models\SaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleItem>
 */
class SaleItemFactory extends Factory
{
    protected $model = SaleItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $product = Product::factory()->create();
        $cantidad = 1;

        return [
            'sale_id' => Sale::factory(),
            'product_id' => $product->id,
            'producto_nombre' => $product->nombre,
            'cantidad' => $cantidad,
            'precio_unitario' => $product->precio,
            'subtotal' => $product->precio,
        ];
    }
}
