<?php

namespace Tests\Feature\Payments;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Payments\Models\Payment;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentQueryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function actingAsRole(string $role, ?Branch $branch = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        if ($branch) {
            $user->branches()->attach($branch->id, ['is_default' => true]);
        }

        Sanctum::actingAs($user);

        return $user;
    }

    private function membership(Branch $branch, ?Customer $customer = null): Membership
    {
        $attributes = ['branch_id' => $branch->id];

        if ($customer) {
            $attributes['customer_id'] = $customer->id;
        }

        return Membership::factory()->create($attributes);
    }

    private function payment(Membership $membership, array $overrides = []): Payment
    {
        return Payment::factory()->create(array_merge([
            'membership_id' => $membership->id,
            'branch_id' => $membership->branch_id,
            'importe' => (float) $membership->precio_final,
        ], $overrides));
    }

    // ── Listado ────────────────────────────────────────────

    public function test_list_returns_paginated_payments(): void
    {
        $branch = Branch::factory()->create();
        $this->payment($this->membership($branch));
        $this->payment($this->membership($branch));
        $this->payment($this->membership($branch));
        $this->actingAsRole('recepcionista', $branch);

        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(3, 'data.data')
            ->assertJsonStructure([
                'res',
                'data' => ['data', 'links', 'meta'],
            ]);
    }

    public function test_list_filters_by_membership(): void
    {
        $branch = Branch::factory()->create();
        $one = $this->membership($branch);
        $two = $this->membership($branch);
        $this->payment($one);
        $this->payment($two);
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/payments?membership_id={$one->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.membership_id', $one->id);
    }

    public function test_list_filters_by_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $this->payment($this->membership($own));
        $this->payment($this->membership($other));
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/payments?branch_id={$own->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.branch_id', $own->id);
    }

    public function test_list_filters_by_payment_method(): void
    {
        $branch = Branch::factory()->create();
        $this->payment($this->membership($branch), ['metodo_pago' => 'efectivo']);
        $this->payment($this->membership($branch), ['metodo_pago' => 'transferencia', 'referencia' => 'TRX-1']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/payments?metodo_pago=transferencia')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.metodo_pago', 'transferencia');
    }

    public function test_list_filters_by_date_range(): void
    {
        $branch = Branch::factory()->create();
        $this->payment($this->membership($branch), ['fecha_pago' => '2026-10-05 10:00:00']);
        $this->payment($this->membership($branch), ['fecha_pago' => '2026-11-10 10:00:00']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/payments?fecha_inicio=2026-11-01&fecha_fin=2026-11-30')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.fecha_pago', '2026-11-10 10:00:00');
    }

    public function test_list_filters_by_customer(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $withCustomer = $this->membership($branch, $customer);
        $other = $this->membership($branch);
        $this->payment($withCustomer);
        $this->payment($other);
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/payments?customer_id={$customer->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.membership_id', $withCustomer->id);
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/payments')->assertUnauthorized();
    }

    // ── Detalle ────────────────────────────────────────────

    public function test_payment_detail_returns_the_full_payload(): void
    {
        $branch = Branch::factory()->create();
        $membership = $this->membership($branch);
        $payment = $this->payment($membership, ['metodo_pago' => 'transferencia', 'referencia' => 'TRX-77']);
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/payments/{$payment->id}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $payment->id)
            ->assertJsonPath('data.importe', 100)
            ->assertJsonPath('data.metodo_pago', 'transferencia')
            ->assertJsonPath('data.referencia', 'TRX-77')
            ->assertJsonPath('data.branch.name', $branch->name)
            ->assertJsonPath('data.membership.id', $membership->id)
            ->assertJsonPath('data.membership.customer.id', $membership->customer_id)
            ->assertJsonPath('data.recibidoPor.id', $payment->recibido_por);
    }

    public function test_unknown_payment_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/payments/999999')->assertNotFound();
    }

    // ── Pagos por membresía ────────────────────────────────

    public function test_payments_of_a_membership(): void
    {
        $branch = Branch::factory()->create();
        $one = $this->membership($branch);
        $two = $this->membership($branch);
        $this->payment($one);
        $this->payment($two);
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/memberships/{$one->id}/payments")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.membership_id', $one->id);
    }

    public function test_unknown_membership_payments_return_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/memberships/999999/payments')->assertNotFound();
    }

    // ── Pagos por cliente ──────────────────────────────────

    public function test_payments_of_a_customer(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $otherCustomer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $membership = $this->membership($branch, $customer);
        $otherMembership = $this->membership($branch, $otherCustomer);
        $this->payment($membership);
        $this->payment($otherMembership);
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/customers/{$customer->id}/payments")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.membership_id', $membership->id);
    }

    public function test_unknown_customer_payments_return_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/999999/payments')->assertNotFound();
    }
}
