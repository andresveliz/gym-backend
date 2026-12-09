<?php

namespace App\Domains\Memberships\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MembershipPlanResource extends JsonResource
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
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'tipo_membresia' => $this->tipo_membresia,
            'dias_duracion' => $this->dias_duracion !== null ? (int) $this->dias_duracion : null,
            'total_sesiones' => $this->total_sesiones !== null ? (int) $this->total_sesiones : null,
            'precio' => $this->precio !== null ? (float) $this->precio : null,
            'access_scope' => $this->access_scope,
            'domingo_acceso' => (bool) $this->domingo_acceso,
            'estado' => $this->estado,
            'promotions' => PromotionResource::collection($this->whenLoaded('promotions')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
