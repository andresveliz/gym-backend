<?php

namespace App\Domains\Products\Resources;

use App\Domains\Payments\Resources\PaymentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded(
                'branch',
                fn () => [
                    'id' => $this->branch->id,
                    'name' => $this->branch->name,
                    'code' => $this->branch->code,
                ],
            ),
            'fecha_venta' => $this->fecha_venta?->toDateTimeString(),
            'vendido_por' => $this->vendido_por,
            'vendidoPor' => $this->whenLoaded(
                'vendidoPor',
                fn () => [
                    'id' => $this->vendidoPor->id,
                    'name' => $this->vendidoPor->name,
                    'email' => $this->vendidoPor->email,
                ],
            ),
            'total' => $this->total !== null ? (float) $this->total : null,
            'estado' => $this->estado,
            'motivo_anulacion' => $this->motivo_anulacion,
            'anulada_por' => $this->anulada_por,
            'anuladaPor' => $this->whenLoaded(
                'anuladaPor',
                fn () => [
                    'id' => $this->anuladaPor->id,
                    'name' => $this->anuladaPor->name,
                    'email' => $this->anuladaPor->email,
                ],
            ),
            'fecha_anulacion' => $this->fecha_anulacion?->toDateTimeString(),
            'items' => SaleItemResource::collection($this->whenLoaded('items')),
            'payment' => $this->whenLoaded(
                'payment',
                fn () => new PaymentResource($this->payment),
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
