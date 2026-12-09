<?php

namespace App\Domains\Branches\Requests;

use App\Domains\Branches\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;

class ChangeBranchStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        $branch = Branch::find($this->route('id'));

        if (! $branch) {
            // Missing branch is reported as 404 by the controller.
            return true;
        }

        return $user->can('update', $branch);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,inactive'],
        ];
    }
}
