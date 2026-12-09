<?php

namespace Database\Factories\Domains\Memberships\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    protected $model = Membership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'membership_plan_id' => MembershipPlan::factory(),
            'branch_id' => Branch::factory(),
            'promotion_id' => null,
            'fecha_inicio' => now('America/La_Paz')->toDateString(),
            'fecha_fin' => null,
            'tipo_membresia_snapshot' => MembershipPlan::TIPO_POR_SESION,
            'dias_duracion_snapshot' => null,
            'total_sesiones_snapshot' => 10,
            'access_scope_snapshot' => MembershipPlan::SCOPE_SINGLE_BRANCH,
            'domingo_acceso_snapshot' => false,
            'precio_original' => 100,
            'cantidad_descuento' => 0,
            'precio_final' => 100,
            'estado' => Membership::ESTADO_ACTIVO,
            'notas' => null,
            'created_by' => User::factory(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Membership::ESTADO_PENDIENTE,
            'fecha_inicio' => now('America/La_Paz')->addDays(5)->toDateString(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Membership::ESTADO_SUSPENDIDO,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Membership::ESTADO_CANCELADO,
        ]);
    }

    public function allBranches(): static
    {
        return $this->state(fn (array $attributes) => [
            'access_scope_snapshot' => MembershipPlan::SCOPE_ALL_BRANCHES,
        ]);
    }

    public function withSundayAccess(): static
    {
        return $this->state(fn (array $attributes) => [
            'domingo_acceso_snapshot' => true,
        ]);
    }
}
