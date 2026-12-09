<?php

namespace Database\Factories\Domains\Attendance\Models;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    protected $model = Attendance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'membership_id' => Membership::factory(),
            'branch_id' => Branch::factory(),
            'asistencia' => now('America/La_Paz'),
            'tipo_asistencia' => Attendance::TIPO_TECLADO,
            'session_consumida' => false,
            'session_movement_id' => null,
            'registrado_por' => User::factory(),
            'notas' => null,
            'idempotency_key' => null,
        ];
    }

    public function manual(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_asistencia' => Attendance::TIPO_MANUAL,
        ]);
    }

    public function consumed(): static
    {
        return $this->state(fn (array $attributes) => [
            'session_consumida' => true,
        ]);
    }
}
