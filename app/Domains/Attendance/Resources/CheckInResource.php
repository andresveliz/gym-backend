<?php

namespace App\Domains\Attendance\Resources;

use App\Domains\Memberships\Services\MembershipSessionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CheckInResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $membership = $this->membership;
        $consumes = $this->session_consumida;

        return [
            'attendance_id' => $this->id,
            'asistencia' => $this->asistencia?->toIso8601String(),
            'tipo_asistencia' => $this->tipo_asistencia,
            'customer' => [
                'id' => $this->customer->id ?? null,
                'codigo' => $this->customer->codigo ?? null,
                'nombres' => $this->customer->nombres ?? null,
                'apellidos' => $this->customer->apellidos ?? null,
                'fotografia' => ($this->customer->fotografia ?? null)
                    ? Storage::disk('public')->url($this->customer->fotografia)
                    : null,
            ],
            'branch' => [
                'id' => $this->branch->id ?? null,
                'name' => $this->branch->name ?? null,
                'code' => $this->branch->code ?? null,
            ],
            'membership' => [
                'id' => $membership->id ?? null,
                'estado' => $membership->estado ?? null,
                'tipo_membresia' => $membership->tipo_membresia_snapshot ?? null,
                'vigencia' => [
                    'fecha_inicio' => $membership?->fecha_inicio?->toDateString(),
                    'fecha_fin' => $membership?->fecha_fin?->toDateString(),
                ],
                'plan' => $membership?->relationLoaded('plan') && $membership->plan
                    ? [
                        'id' => $membership->plan->id,
                        'nombre' => $membership->plan->nombre,
                        'tipo_membresia' => $membership->plan->tipo_membresia,
                    ]
                    : null,
            ],
            // Balance after this entry, only meaningful for session plans.
            'saldo_sesiones' => $consumes && $membership
                ? app(MembershipSessionService::class)->balance($membership->id)
                : null,
            'session_consumida' => (bool) $this->session_consumida,
            'session_movement_id' => $this->session_movement_id,
            'registrado_por' => $this->registrado_por,
        ];
    }
}
