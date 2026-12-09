<?php

namespace App\Domains\AccessControl\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class AssignUserBranchRequest extends FormRequest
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

        return $user->can('assignBranches', $target);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
