<?php

namespace App\Domains\Reports\Requests;

use App\Domains\Reports\Report;
use Illuminate\Foundation\Http\FormRequest;

class DashboardReportRequest extends FormRequest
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
            'fecha' => ['sometimes', 'nullable', 'date'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
        ];
    }
}
