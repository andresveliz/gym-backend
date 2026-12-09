<?php

namespace App\Domains\Attendance\Requests;

use App\Domains\Attendance\Models\Attendance;
use Illuminate\Foundation\Http\FormRequest;

class CheckInAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Attendance::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ci' => ['required', 'string', 'digits_between:1,10'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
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
