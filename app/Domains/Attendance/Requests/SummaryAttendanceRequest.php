<?php

namespace App\Domains\Attendance\Requests;

use App\Domains\Attendance\Models\Attendance;
use Illuminate\Foundation\Http\FormRequest;

class SummaryAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('summary', Attendance::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fecha' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
