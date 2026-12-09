<?php

namespace Database\Factories\Domains\Customers\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ci = fake()->unique()->numerify('#######');

        return [
            'registro_branch_id' => Branch::factory(),
            'codigo' => $ci,
            'nombres' => fake()->firstName(),
            'apellidos' => fake()->lastName(),
            'ci' => $ci,
            'celular' => fake()->numerify('##########'),
            'fecha_nacimiento' => fake()->date('Y-m-d', '-18 years'),
            'genero' => fake()->randomElement(['male', 'female', 'other']),
            'fotografia' => null,
            'notas' => null,
            'estado' => Customer::STATUS_ACTIVE,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Customer::STATUS_INACTIVE,
        ]);
    }
}
