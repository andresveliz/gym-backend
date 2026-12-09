<?php

namespace App\Domains\Customers\Requests;

use App\Domains\Customers\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        $customer = Customer::find($this->route('id'));

        if (! $customer) {
            // Missing customer is reported as 404 by the controller.
            return true;
        }

        return $user->can('update', $customer);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = $this->route('id') ?? 'NULL';

        return [
            'registro_branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'nombres' => ['sometimes', 'string', 'max:100'],
            'apellidos' => ['sometimes', 'string', 'max:100'],
            'ci' => ['sometimes', 'string', 'digits_between:1,10', "unique:customers,ci,{$id},id"],
            'celular' => ['sometimes', 'string', 'max:20'],
            'fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
            'genero' => ['nullable', 'string', 'in:male,female,other'],
            'notas' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
