<?php

namespace App\Domains\Payments\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'membership_id' => $this->membership_id,
            'attendance_id' => $this->attendance_id,
            'sale_id' => $this->sale_id,
            'membership' => $this->whenLoaded(
                'membership',
                fn () => [
                    'id' => $this->membership->id,
                    'customer_id' => $this->membership->customer_id,
                    'customer' => $this->membership->relationLoaded('customer')
                        ? [
                            'id' => $this->membership->customer->id,
                            'codigo' => $this->membership->customer->codigo,
                            'nombres' => $this->membership->customer->nombres,
                            'apellidos' => $this->membership->customer->apellidos,
                            'ci' => $this->membership->customer->ci,
                        ]
                        : null,
                    'precio_final' => $this->membership->precio_final !== null
                        ? (float) $this->membership->precio_final
                        : null,
                    'estado' => $this->membership->estado,
                ],
            ),
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded(
                'branch',
                fn () => [
                    'id' => $this->branch->id,
                    'name' => $this->branch->name,
                    'code' => $this->branch->code,
                ],
            ),
            'importe' => $this->importe !== null ? (float) $this->importe : null,
            'metodo_pago' => $this->metodo_pago,
            'referencia' => $this->referencia,
            'observaciones' => $this->observaciones,
            'fecha_pago' => $this->fecha_pago?->toDateTimeString(),
            'recibido_por' => $this->recibido_por,
            'recibidoPor' => $this->whenLoaded(
                'recibidoPor',
                fn () => [
                    'id' => $this->recibidoPor->id,
                    'name' => $this->recibidoPor->name,
                    'email' => $this->recibidoPor->email,
                ],
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
