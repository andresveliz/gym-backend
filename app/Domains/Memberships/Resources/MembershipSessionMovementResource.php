<?php

namespace App\Domains\Memberships\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MembershipSessionMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'membership_id' => $this->membership_id,
            'tipo_movimiento' => $this->tipo_movimiento,
            'cantidad' => (int) $this->cantidad,
            'descripcion' => $this->descripcion,
            'creado_por' => $this->creado_por,
            'creator' => $this->whenLoaded(
                'creator',
                fn () => [
                    'id' => $this->creator->id,
                    'name' => $this->creator->name,
                    'email' => $this->creator->email,
                ],
            ),
            'created_at' => $this->created_at,
        ];
    }
}
