<?php

namespace App\Domains\Products\Requests;

use App\Domains\Products\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

class IndexSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Sale::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fecha_inicio' => ['sometimes', 'date'],
            'fecha_fin' => ['sometimes', 'date', 'after_or_equal:fecha_inicio'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'vendido_por' => ['sometimes', 'integer', 'exists:users,id'],
            'estado' => ['sometimes', 'string', 'in:activa,anulada'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
