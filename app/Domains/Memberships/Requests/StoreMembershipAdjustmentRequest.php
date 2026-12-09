<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Membership;
use Illuminate\Foundation\Http\FormRequest;

class StoreMembershipAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $membership = Membership::find($this->route('id'));

        if (! $membership) {
            // Missing membership is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('sessionsAdjust', $membership) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'direccion' => ['required', 'string', 'in:increase,decrease'],
            'motivo' => ['required', 'string', 'max:500'],
        ];
    }
}
