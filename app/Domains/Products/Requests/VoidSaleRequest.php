<?php

namespace App\Domains\Products\Requests;

use App\Domains\Products\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

class VoidSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sale = Sale::find($this->route('id'));

        if (! $sale) {
            // Missing sale is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('void', $sale) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'El motivo de anulación es obligatorio.',
            'motivo.min' => 'El motivo de anulación debe tener al menos 3 caracteres.',
        ];
    }
}
