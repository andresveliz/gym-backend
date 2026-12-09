<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Membership;
use Illuminate\Foundation\Http\FormRequest;

class IndexMembershipHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Customer access itself is checked by the controller through
        // CustomerPolicy::view.
        return $this->user()?->can('viewAny', Membership::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
