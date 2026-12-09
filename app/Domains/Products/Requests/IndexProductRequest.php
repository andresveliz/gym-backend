<?php

namespace App\Domains\Products\Requests;

use App\Domains\Products\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class IndexProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Product::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', 'string', 'in:activo,inactivo'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'vencimiento' => ['sometimes', 'string', 'in:por_vencer,vencido'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
