<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Promotion::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'tipo_descuento' => ['required', 'string', 'in:porcentaje,fixed'],
            'valor_descuento' => [
                'required',
                'numeric',
                'min:0',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->input('tipo_descuento') === 'porcentaje' && (float) $value > 100) {
                        $fail('El porcentaje de descuento no puede superar 100.');
                    }

                    if ($this->input('tipo_descuento') === 'fixed' && (float) $value <= 0) {
                        $fail('El descuento fijo debe ser mayor a cero.');
                    }
                },
            ],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'estado' => ['sometimes', 'string', 'in:activo,inactivo'],
            'plan_ids' => ['required', 'array', 'min:1'],
            'plan_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('membership_plans', 'id')->whereNull('deleted_at'),
            ],
        ];
    }
}
