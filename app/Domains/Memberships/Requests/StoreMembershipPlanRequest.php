<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\MembershipPlan;
use Illuminate\Foundation\Http\FormRequest;

class StoreMembershipPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', MembershipPlan::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'tipo_membresia' => ['required', 'string', 'in:por_tiempo,por_sesion,hibrido'],
            'dias_duracion' => [
                'nullable',
                'integer',
                'min:1',
                'max:3650',
                'required_if:tipo_membresia,por_tiempo',
                'required_if:tipo_membresia,por_sesion',
                'required_if:tipo_membresia,hibrido',
            ],
            'total_sesiones' => [
                'nullable',
                'integer',
                'min:1',
                'max:100000',
                'required_if:tipo_membresia,por_sesion',
                'required_if:tipo_membresia,hibrido',
            ],
            // Every plan must bill an amount greater than zero.
            'precio' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'access_scope' => ['sometimes', 'string', 'in:single_branch,all_branches'],
            'domingo_acceso' => ['sometimes', 'boolean'],
            'estado' => ['sometimes', 'string', 'in:activo,inactivo'],
        ];
    }
}
