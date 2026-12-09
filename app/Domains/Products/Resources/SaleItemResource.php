<?php

namespace App\Domains\Products\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'producto_nombre' => $this->producto_nombre,
            'cantidad' => (int) $this->cantidad,
            'precio_unitario' => $this->precio_unitario !== null ? (float) $this->precio_unitario : null,
            'subtotal' => $this->subtotal !== null ? (float) $this->subtotal : null,
        ];
    }
}
