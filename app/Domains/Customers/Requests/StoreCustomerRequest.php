<?php

namespace App\Domains\Customers\Requests;

use App\Domains\Customers\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Customer::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registro_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'nombres' => ['required', 'string', 'max:100'],
            'apellidos' => ['required', 'string', 'max:100'],
            'ci' => ['required', 'string', 'digits_between:1,10', 'unique:customers,ci'],
            'celular' => ['required', 'string', 'max:20'],
            'fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
            'genero' => ['nullable', 'string', 'in:male,female,other'],
            'notas' => ['nullable', 'string', 'max:5000'],
            'estado' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
