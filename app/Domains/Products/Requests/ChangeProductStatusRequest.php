<?php

namespace App\Domains\Products\Requests;

use App\Domains\Products\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class ChangeProductStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = Product::find($this->route('id'));

        if (! $product) {
            // Missing product is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('changeStatus', $product) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', 'in:activo,inactivo'],
        ];
    }
}
