<?php

namespace App\Domains\Products\Requests;

use App\Domains\Products\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'codigo' => ['nullable', 'string', 'max:30'],
            // Every product must be sold for an amount greater than zero.
            'precio' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:999999'],
            // Optional; past dates are allowed (stock received expired).
            'fecha_vencimiento' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
