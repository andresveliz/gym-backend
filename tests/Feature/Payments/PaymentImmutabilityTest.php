<?php

namespace Tests\Feature\Payments;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\Promotion;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Payments\Models\Payment;
use App\Domains\Payments\Services\PaymentService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentImmutabilityTest extends TestCase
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

    // ── Un pago por membresía ──────────────────────────────

    public function test_second_payment_for_the_same_membership_is_rejected(): void
    {
        $membership = Membership::factory()->create(['precio_final' => 100]);
        $user = User::factory()->create();
        $service = app(PaymentService::class);

        $service->registerForMembership($membership, ['metodo' => 'efectivo'], $user);

        try {
            $service->registerForMembership($membership, ['metodo' => 'transferencia'], $user);
            $this->fail('Se esperaba una PaymentException por pago duplicado.');
        } catch (PaymentException $e) {
            $this->assertSame(409, $e->status());
        }

        $this->assertSame(1, Payment::count());
    }

    public function test_database_rejects_a_second_payment_row_for_the_same_membership(): void
    {
        $payment = Payment::factory()->create();

        try {
            Payment::factory()->create([
                'membership_id' => $payment->membership_id,
                'branch_id' => $payment->branch_id,
            ]);
            $this->fail('Se esperaba una violación de la restricción única de membership_id.');
        } catch (QueryException) {
            $this->assertSame(1, Payment::count());
        }
    }

    // ── Sin edición ni eliminación ─────────────────────────

    public function test_payment_cannot_be_updated(): void
    {
        $payment = Payment::factory()->create();
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/payments/{$payment->id}", ['importe' => 1])
            ->assertStatus(405);

        $this->patchJson("/api/v1/payments/{$payment->id}", ['importe' => 1])
            ->assertStatus(405);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'importe' => 100,
        ]);
    }

    public function test_payment_cannot_be_deleted(): void
    {
        $payment = Payment::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/payments/{$payment->id}")->assertStatus(405);

        $this->assertDatabaseHas('payments', ['id' => $payment->id]);
    }

    public function test_standalone_payment_creation_is_not_exposed(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/payments', ['importe' => 100])->assertStatus(405);

        $this->assertSame(0, Payment::count());
    }

    // ── Importe inmutable ──────────────────────────────────

    public function test_payment_importe_is_not_affected_by_later_plan_price_changes(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);
        $this->actingAsRole('recepcionista', $branch);

        $this->postJson('/api/v1/memberships', [
            'customer_id' => $customer->id,
            'membership_plan_id' => $plan->id,
            'branch_id' => $branch->id,
            'payment' => ['metodo' => 'efectivo'],
        ])->assertCreated();

        $plan->update(['precio' => 300]);

        $payment = Payment::firstOrFail();
        $membership = Membership::firstOrFail();

        $this->assertSame(100.0, (float) $payment->importe);
        $this->assertSame(100.0, (float) $membership->precio_final);
        $this->assertSame((float) $membership->precio_final, (float) $payment->importe);
    }

    public function test_payment_importe_is_not_affected_by_later_promotion_changes(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null, 'precio' => 200]);
        $promotion = Promotion::factory()->fixed()->create(['valor_descuento' => 50]);
        $promotion->plans()->attach($plan->id);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', [
            'customer_id' => $customer->id,
            'membership_plan_id' => $plan->id,
            'branch_id' => $branch->id,
            'promotion_id' => $promotion->id,
            'payment' => ['metodo' => 'efectivo'],
        ])->assertCreated();

        $promotion->update(['valor_descuento' => 10]);

        $payment = Payment::firstOrFail();
        $this->assertSame(150.0, (float) $payment->importe);
    }
}
