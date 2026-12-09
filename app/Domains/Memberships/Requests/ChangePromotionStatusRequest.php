<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;

class ChangePromotionStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $promotion = Promotion::find($this->route('id'));

        if (! $promotion) {
            // Missing promotion is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('changeStatus', $promotion) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', 'in:activo,inactivo'],
        ];
    }
}
