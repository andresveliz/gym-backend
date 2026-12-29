<?php

namespace App\Domains\AccessControl\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        $target = User::find($this->route('id'));

        if (! $target) {
            // Missing target is reported as 404 by the service layer.
            return true;
        }

        if (! $user->can('updateRoles', $target)) {
            return false;
        }

        // Only a super-admin may grant the super-admin role.
        $roles = $this->input('roles', []);
        if (is_array($roles) && in_array('super-admin', $roles, true) && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'exists:roles,name'],
        ];
    }
}
