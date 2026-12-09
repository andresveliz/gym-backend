<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\MembershipPlan;
use Illuminate\Foundation\Http\FormRequest;

class ChangeMembershipPlanStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = MembershipPlan::find($this->route('id'));

        if (! $plan) {
            // Missing plan is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('changeStatus', $plan) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', 'in:activo,inactivo'],
        ];
    }
}
