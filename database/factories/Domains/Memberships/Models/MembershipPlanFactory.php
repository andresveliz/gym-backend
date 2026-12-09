<?php

namespace Database\Factories\Domains\Memberships\Models;

use App\Domains\Memberships\Models\MembershipPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MembershipPlan>
 */
class MembershipPlanFactory extends Factory
{
    protected $model = MembershipPlan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'nombre' => 'Plan '.fake()->unique()->words(2, true),
            'descripcion' => fake()->sentence(),
            'tipo_membresia' => MembershipPlan::TIPO_POR_SESION,
            'dias_duracion' => null,
            'total_sesiones' => 10,
            'precio' => 100,
            'access_scope' => MembershipPlan::SCOPE_SINGLE_BRANCH,
            'domingo_acceso' => false,
            'estado' => MembershipPlan::ESTADO_ACTIVO,
        ];
    }

    public function time(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_membresia' => MembershipPlan::TIPO_POR_TIEMPO,
            'dias_duracion' => 30,
            'total_sesiones' => null,
        ]);
    }

    public function hybrid(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_membresia' => MembershipPlan::TIPO_HIBRIDO,
            'dias_duracion' => 30,
            'total_sesiones' => 20,
        ]);
    }

    public function allBranches(): static
    {
        return $this->state(fn (array $attributes) => [
            'access_scope' => MembershipPlan::SCOPE_ALL_BRANCHES,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => MembershipPlan::ESTADO_INACTIVO,
        ]);
    }
}
