<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;

class IndexPromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Promotion::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', 'string', 'in:activo,inactivo'],
            'en_vigencia' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
