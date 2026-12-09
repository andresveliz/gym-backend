<?php

namespace App\Domains\Products\Requests;

use App\Domains\Products\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = Product::find($this->route('id'));

        if (! $product) {
            // Missing product is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('update', $product) ?? false;
    }

    /**
     * The branch never changes; stock is editable as a manual
     * inventory correction.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'string', 'max:100'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'codigo' => ['sometimes', 'nullable', 'string', 'max:30'],
            'precio' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999.99'],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:999999'],
            'fecha_vencimiento' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
