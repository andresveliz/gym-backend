<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Membership;
use Illuminate\Foundation\Http\FormRequest;

class ChangeMembershipStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $membership = Membership::find($this->route('id'));

        if (! $membership) {
            // Missing membership is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('changeStatus', $membership) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 'expirado' is accepted here so the service can answer with a
            // precise 422 explaining it is a derived state.
            'estado' => ['required', 'string', 'in:pendiente,activo,expirado,suspendido,cancelado'],
        ];
    }
}
