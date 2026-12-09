<?php

namespace App\Domains\Customers\Requests;

use App\Domains\Customers\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerPhotoRequest extends FormRequest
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

        return $user->can('uploadPhoto', $customer);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fotografia' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fotografia.mimes' => 'La fotografía debe ser un archivo JPG, JPEG, PNG o WebP.',
            'fotografia.max' => 'La fotografía no debe superar los 2 MB.',
        ];
    }
}
