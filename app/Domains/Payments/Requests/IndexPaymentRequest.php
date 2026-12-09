<?php

namespace App\Domains\Payments\Requests;

use App\Domains\Payments\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Payment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'integer'],
            'membership_id' => ['sometimes', 'integer'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'metodo_pago' => ['sometimes', 'string', Rule::in(Payment::METODOS)],
            'fecha_inicio' => ['sometimes', 'date'],
            'fecha_fin' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
