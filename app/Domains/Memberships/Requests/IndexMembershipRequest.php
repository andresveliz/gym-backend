<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Membership;
use Illuminate\Foundation\Http\FormRequest;

class IndexMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Membership::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', 'string', 'in:pendiente,activo,expirado,suspendido,cancelado'],
            'customer_id' => ['sometimes', 'integer'],
            'plan_id' => ['sometimes', 'integer'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
