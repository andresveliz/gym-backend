<?php

namespace App\Domains\Customers\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Minimal payload for code lookups (attendance check-ins): no personal
 * details such as document, phone, birth date, gender, photo or notes.
 */
class CustomerLookupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'nombres' => $this->nombres,
            'apellidos' => $this->apellidos,
            'estado' => $this->estado,
            'registro_branch_id' => $this->registro_branch_id,
        ];
    }
}
