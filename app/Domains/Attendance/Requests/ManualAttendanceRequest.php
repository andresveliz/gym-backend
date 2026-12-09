<?php

namespace App\Domains\Attendance\Requests;

use App\Domains\Attendance\Models\Attendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ManualAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('createManual', Attendance::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ci' => ['required', 'string', 'digits_between:1,10'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'motivo' => ['required', 'string', 'max:500'],
            'notas' => ['nullable', 'string', 'max:5000'],
            'membership_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('memberships', 'id')->whereNull('deleted_at'),
            ],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'min:8', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ci.required' => 'El CI es obligatorio.',
            'ci.digits_between' => 'El CI debe ser numérico y tener hasta 10 dígitos.',
        ];
    }
}
