<?php

namespace Database\Factories\Domains\Products\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Products\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'nombre' => 'Producto '.fake()->unique()->words(2, true),
            'descripcion' => fake()->sentence(),
            'codigo' => strtoupper(fake()->unique()->bothify('PRD-####')),
            'precio' => 25,
            'stock' => 10,
            'estado' => Product::ESTADO_ACTIVO,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Product::ESTADO_INACTIVO,
        ]);
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock' => 0,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_vencimiento' => now('America/La_Paz')->subDays(5)->toDateString(),
        ]);
    }

    public function expiring(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_vencimiento' => now('America/La_Paz')->addDays(5)->toDateString(),
        ]);
    }
}
