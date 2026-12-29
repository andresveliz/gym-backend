<?php

namespace App\Domains\Products\Requests;

use App\Domains\Payments\Models\Payment;
use App\Domains\Products\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A sale registers a sale AND charges a payment.
        return $this->user()?->can('create', Sale::class) ?? false
            && $this->user()?->can('create', Payment::class) ?? false;
    }

    /**
     * Prices and totals are never accepted from the client: they are
     * computed from the product catalog inside the transaction.
     * `user_id` optionally selects who made the sale (defaults to the
     * authenticated user); branch access of the selected seller is
     * enforced in the service.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
            'metodo' => ['required', 'string', Rule::in(Payment::METODOS)],
            'referencia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id', 'distinct'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'La sucursal es obligatoria.',
            'idempotency_key.required' => 'La clave idempotente es obligatoria.',
            'metodo.required' => 'El método de pago es obligatorio.',
            'user_id.exists' => 'El usuario seleccionado no existe.',
            'items.required' => 'La venta debe incluir al menos un producto.',
            'items.min' => 'La venta debe incluir al menos un producto.',
            'items.*.product_id.distinct' => 'Cada producto solo puede aparecer una vez en la venta.',
            'items.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
        ];
    }
}
