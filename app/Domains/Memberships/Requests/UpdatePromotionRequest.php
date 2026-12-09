<?php

namespace App\Domains\Memberships\Requests;

use App\Domains\Memberships\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePromotionRequest extends FormRequest
{
    private ?Promotion $promotion = null;

    public function authorize(): bool
    {
        $this->promotion = Promotion::find($this->route('id'));

        if (! $this->promotion) {
            // Missing promotion is reported as 404 by the controller.
            return true;
        }

        return $this->user()?->can('update', $this->promotion) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $promotion = $this->promotion ?? Promotion::find($this->route('id'));

        return [
            'nombre' => ['sometimes', 'string', 'max:100'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'tipo_descuento' => ['sometimes', 'string', 'in:porcentaje,fixed'],
            'valor_descuento' => [
                'sometimes',
                'numeric',
                'min:0',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $tipo = $this->input('tipo_descuento')
                        ?? $promotion?->tipo_descuento;

                    if ($tipo === 'porcentaje' && (float) $value > 100) {
                        $fail('El porcentaje de descuento no puede superar 100.');
                    }

                    if ($tipo === 'fixed' && (float) $value <= 0) {
                        $fail('El descuento fijo debe ser mayor a cero.');
                    }
                },
            ],
            'fecha_inicio' => ['sometimes', 'date'],
            'fecha_fin' => [
                'sometimes',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($promotion): void {
                    $inicio = $this->input('fecha_inicio')
                        ?? $promotion?->fecha_inicio?->toDateString();

                    if ($inicio !== null && (string) $value < (string) $inicio) {
                        $fail('La fecha de fin debe ser posterior o igual a la fecha de inicio.');
                    }
                },
            ],
            'plan_ids' => ['sometimes', 'array', 'min:1'],
            'plan_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('membership_plans', 'id')->whereNull('deleted_at'),
            ],
        ];
    }
}
