<?php

namespace App\Domains\Attendance\Requests;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Payments\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuestAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A guest session registers an attendance AND charges a payment.
        return $this->user()?->can('create', Attendance::class) ?? false
            && $this->user()?->can('create', Payment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
            'metodo' => ['required', 'string', Rule::in(Payment::METODOS)],
            'referencia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notas' => ['sometimes', 'nullable', 'string', 'max:1000'],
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
            'metodo.in' => 'El método de pago no es válido.',
        ];
    }
}
