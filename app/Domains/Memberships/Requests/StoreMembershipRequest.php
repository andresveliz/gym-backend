<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Membership;
use App\Domains\Payments\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        // Contracting a membership always registers its full payment.
        return $user->can('create', Membership::class)
            && $user->can('create', Payment::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->whereNull('deleted_at'),
            ],
            'membership_plan_id' => [
                'required',
                'integer',
                Rule::exists('membership_plans', 'id')->whereNull('deleted_at'),
            ],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'promotion_id' => [
                'nullable',
                'integer',
                Rule::exists('promotions', 'id')->whereNull('deleted_at'),
            ],
            'fecha_inicio' => ['nullable', 'date'],
            'notas' => ['nullable', 'string', 'max:5000'],
            'payment' => ['required', 'array'],
            'payment.metodo' => ['required', 'string', Rule::in(Payment::METODOS)],
            'payment.referencia' => ['nullable', 'string', 'max:100'],
            'payment.observaciones' => ['nullable', 'string', 'max:500'],
            // The amount is computed from the membership snapshot only;
            // a client-supplied amount must be rejected explicitly.
            'payment.importe' => ['prohibited'],
        ];
    }
}
