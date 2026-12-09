<?php

namespace Database\Factories\Domains\Branches\Models;

use App\Domains\Branches\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Gym',
            'code' => strtoupper(fake()->unique()->bothify('BR-###??')),
            'address' => fake()->address(),
            'phone' => fake()->numerify('##########'),
            'status' => 'active',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'inactive',
        ]);
    }
}
