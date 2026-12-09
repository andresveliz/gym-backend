<?php

namespace App\Domains\Attendance\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class AttendanceResource extends JsonResource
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
                    'fotografia' => $this->customer->fotografia
                        ? Storage::disk('public')->url($this->customer->fotografia)
                        : null,
                ],
            ),
            'membership_id' => $this->membership_id,
            'membership' => $this->whenLoaded(
                'membership',
                fn () => [
                    'id' => $this->membership->id,
                    'estado' => $this->membership->estado,
                    'tipo_membresia_snapshot' => $this->membership->tipo_membresia_snapshot,
                    'fecha_inicio' => $this->membership->fecha_inicio?->toDateString(),
                    'fecha_fin' => $this->membership->fecha_fin?->toDateString(),
                    'plan' => $this->membership->relationLoaded('plan') && $this->membership->plan
                        ? [
                            'id' => $this->membership->plan->id,
                            'nombre' => $this->membership->plan->nombre,
                            'tipo_membresia' => $this->membership->plan->tipo_membresia,
                        ]
                        : null,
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
            'asistencia' => $this->asistencia?->toIso8601String(),
            'tipo_asistencia' => $this->tipo_asistencia,
            'session_consumida' => (bool) $this->session_consumida,
            'session_movement_id' => $this->session_movement_id,
            'registrado_por' => $this->registrado_por,
            'registeredBy' => $this->whenLoaded(
                'registeredBy',
                fn () => [
                    'id' => $this->registeredBy->id,
                    'name' => $this->registeredBy->name,
                    'email' => $this->registeredBy->email,
                ],
            ),
            'notas' => $this->notas,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
