<?php

namespace App\Domains\Attendance\Requests;

use App\Domains\Attendance\Models\Attendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Attendance::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fecha_inicio' => ['sometimes', 'nullable', 'date'],
            'fecha_fin' => ['sometimes', 'nullable', 'date'],
            'customer_id' => ['sometimes', 'integer'],
            'codigo' => ['sometimes', 'string', 'max:100'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'membership_id' => ['sometimes', 'integer'],
            'tipo_asistencia' => ['sometimes', 'string', Rule::in([
                Attendance::TIPO_TECLADO,
                Attendance::TIPO_MANUAL,
                Attendance::TIPO_INVITADO,
            ])],
            'registrado_por' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
