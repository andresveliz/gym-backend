<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\MembershipPlan;
use Illuminate\Foundation\Http\FormRequest;

class IndexMembershipPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', MembershipPlan::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:100'],
            'tipo' => ['sometimes', 'string', 'in:por_tiempo,por_sesion,hibrido'],
            'estado' => ['sometimes', 'string', 'in:activo,inactivo'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
