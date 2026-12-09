<?php

namespace App\Domains\Customers\Requests;

use App\Domains\Customers\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

class ChangeCustomerStatusRequest extends FormRequest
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

        return $user->can('changeStatus', $customer);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', 'in:active,inactive'],
        ];
    }
}
