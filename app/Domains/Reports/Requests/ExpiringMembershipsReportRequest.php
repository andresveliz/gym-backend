<?php

namespace App\Domains\Reports\Requests;

use App\Domains\Reports\Report;
use Illuminate\Foundation\Http\FormRequest;

class ExpiringMembershipsReportRequest extends FormRequest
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
            'dias' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
        ];
    }
}
