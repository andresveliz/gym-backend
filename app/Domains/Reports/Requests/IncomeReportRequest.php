<?php

namespace App\Domains\Reports\Requests;

use App\Domains\Payments\Models\Payment;
use App\Domains\Reports\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IncomeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Report::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fecha_inicio' => ['nullable', 'date', 'required_with:fecha_fin'],
            'fecha_fin' => ['nullable', 'date', 'required_with:fecha_inicio', 'after_or_equal:fecha_inicio'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'metodo_pago' => ['sometimes', 'string', Rule::in(Payment::METODOS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fecha_fin.after_or_equal' => 'La fecha fin debe ser mayor o igual a la fecha inicio.',
            'fecha_fin.required_with' => 'La fecha fin es obligatoria cuando se envía la fecha inicio.',
            'fecha_inicio.required_with' => 'La fecha inicio es obligatoria cuando se envía la fecha fin.',
        ];
    }
}
