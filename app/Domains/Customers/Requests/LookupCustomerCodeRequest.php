<?php

namespace App\Domains\Customers\Requests;

use App\Domains\Customers\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorization for the code lookup used by future attendance
 * check-ins: a dedicated permission (customers.lookup) with a minimal
 * response payload, independent from customers.view.
 */
class LookupCustomerCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lookupCode', Customer::class) ?? false;
    }

    /**
     * Route parameters are not part of the request input, so the {code}
     * segment must be merged before validation.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return array_merge($this->all(), ['code' => $this->route('code')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^\d{1,10}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'El código debe ser numérico.',
        ];
    }
}
