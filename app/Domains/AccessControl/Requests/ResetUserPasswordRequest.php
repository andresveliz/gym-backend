<?php

namespace App\Domains\AccessControl\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ResetUserPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        $target = User::find($this->route('id'));

        if (! $target) {
            // Missing target is reported as 404 by the controller.
            return true;
        }

        return $user->can('resetPassword', $target);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
