<?php

namespace Database\Factories\Domains\Payments\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Payments\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'membership_id' => Membership::factory(),
            'branch_id' => Branch::factory(),
            'importe' => 100,
            'metodo_pago' => Payment::METODO_EFECTIVO,
            'referencia' => null,
            'observaciones' => null,
            'fecha_pago' => now('America/La_Paz'),
            'recibido_por' => User::factory(),
        ];
    }

    public function transferencia(): static
    {
        return $this->state(fn (array $attributes) => [
            'metodo_pago' => Payment::METODO_TRANSFERENCIA,
            'referencia' => 'TRX-'.fake()->unique()->numberBetween(1000, 999999),
        ]);
    }
}
