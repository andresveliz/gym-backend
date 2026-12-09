<?php

namespace App\Domains\Customers\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'registro_branch_id' => $this->registro_branch_id,
            'registration_branch' => $this->whenLoaded(
                'registrationBranch',
                fn () => [
                    'id' => $this->registrationBranch->id,
                    'name' => $this->registrationBranch->name,
                    'code' => $this->registrationBranch->code,
                ],
            ),
            'nombres' => $this->nombres,
            'apellidos' => $this->apellidos,
            'ci' => $this->ci,
            'celular' => $this->celular,
            'fecha_nacimiento' => $this->fecha_nacimiento?->toDateString(),
            'genero' => $this->genero,
            'fotografia' => $this->fotografia
                ? Storage::disk('public')->url($this->fotografia)
                : null,
            'notas' => $this->notas,
            'estado' => $this->estado,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
