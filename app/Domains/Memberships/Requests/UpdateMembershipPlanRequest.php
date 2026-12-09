<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\MembershipPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMembershipPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = MembershipPlan::find($this->route('id'));

        if (! $plan) {
            // Missing plan is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('update', $plan) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'nombre' => ['sometimes', 'string', 'max:100'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'tipo_membresia' => ['sometimes', 'string', 'in:por_tiempo,por_sesion,hibrido'],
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
            'precio' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999.99'],
            'access_scope' => ['sometimes', 'string', Rule::in(['single_branch', 'all_branches'])],
            'domingo_acceso' => ['sometimes', 'boolean'],
        ];
    }
}
