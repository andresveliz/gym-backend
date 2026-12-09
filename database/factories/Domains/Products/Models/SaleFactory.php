<?php

namespace Database\Factories\Domains\Products\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Products\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    protected $model = Sale::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'fecha_venta' => now('America/La_Paz'),
            'vendido_por' => User::factory(),
            'total' => 100,
            'estado' => Sale::ESTADO_ACTIVA,
            'idempotency_key' => 'sale-'.fake()->unique()->uuid(),
        ];
    }

    public function voided(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Sale::ESTADO_ANULADA,
            'motivo_anulacion' => 'Anulación de prueba',
            'fecha_anulacion' => now('America/La_Paz'),
        ]);
    }
}
