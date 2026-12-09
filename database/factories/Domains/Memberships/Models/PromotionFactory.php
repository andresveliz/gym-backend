<?php

namespace Database\Factories\Domains\Memberships\Models;

use App\Domains\Memberships\Models\Promotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    protected $model = Promotion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $today = now('America/La_Paz')->toDateString();

        return [
            'nombre' => 'Promo '.fake()->unique()->words(2, true),
            'descripcion' => fake()->sentence(),
            'tipo_descuento' => Promotion::TIPO_PORCENTAJE,
            'valor_descuento' => 10,
            'fecha_inicio' => $today,
            'fecha_fin' => now('America/La_Paz')->addDays(30)->toDateString(),
            'estado' => Promotion::ESTADO_ACTIVO,
        ];
    }

    public function fixed(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_descuento' => Promotion::TIPO_FIXED,
            'valor_descuento' => 20,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Promotion::ESTADO_INACTIVO,
        ]);
    }

    public function upcoming(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_inicio' => now('America/La_Paz')->addDays(10)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->addDays(40)->toDateString(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_inicio' => now('America/La_Paz')->subDays(40)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->subDays(10)->toDateString(),
        ]);
    }
}
