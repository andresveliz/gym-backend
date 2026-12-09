<?php

namespace App\Domains\Memberships\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MembershipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded(
                'customer',
                fn () => [
                    'id' => $this->customer->id,
                    'codigo' => $this->customer->codigo,
                    'nombres' => $this->customer->nombres,
                    'apellidos' => $this->customer->apellidos,
                    'ci' => $this->customer->ci,
                    'celular' => $this->customer->celular ?? null,
                ],
            ),
            'membership_plan_id' => $this->membership_plan_id,
            'plan' => $this->whenLoaded(
                'plan',
                fn () => [
                    'id' => $this->plan->id,
                    'nombre' => $this->plan->nombre,
                    'tipo_membresia' => $this->plan->tipo_membresia,
                    'precio' => $this->plan->precio !== null ? (float) $this->plan->precio : null,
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
            'promotion_id' => $this->promotion_id,
            'promotion' => $this->whenLoaded(
                'promotion',
                fn () => [
                    'id' => $this->promotion->id,
                    'nombre' => $this->promotion->nombre,
                    'tipo_descuento' => $this->promotion->tipo_descuento,
                    'valor_descuento' => $this->promotion->valor_descuento !== null
                        ? (float) $this->promotion->valor_descuento
                        : null,
                ],
            ),
            'fecha_inicio' => $this->fecha_inicio?->toDateString(),
            'fecha_fin' => $this->fecha_fin?->toDateString(),
            'tipo_membresia_snapshot' => $this->tipo_membresia_snapshot,
            'dias_duracion_snapshot' => $this->dias_duracion_snapshot !== null
                ? (int) $this->dias_duracion_snapshot
                : null,
            'total_sesiones_snapshot' => $this->total_sesiones_snapshot !== null
                ? (int) $this->total_sesiones_snapshot
                : null,
            'access_scope_snapshot' => $this->access_scope_snapshot,
            'domingo_acceso_snapshot' => (bool) $this->domingo_acceso_snapshot,
            'precio_original' => $this->precio_original !== null ? (float) $this->precio_original : null,
            'cantidad_descuento' => $this->cantidad_descuento !== null ? (float) $this->cantidad_descuento : null,
            'precio_final' => $this->precio_final !== null ? (float) $this->precio_final : null,
            'estado' => $this->estado,
            'notas' => $this->notas,
            'created_by' => $this->created_by,
            'createdBy' => $this->whenLoaded(
                'createdBy',
                fn () => [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'email' => $this->createdBy->email,
                ],
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
