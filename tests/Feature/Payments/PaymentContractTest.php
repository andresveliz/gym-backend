<?php

namespace Tests\Feature\Payments;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\MembershipSessionMovement;
use App\Domains\Memberships\Models\Promotion;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Payments\Models\Payment;
use App\Domains\Payments\Services\PaymentService;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentContractTest extends TestCase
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

    /**
     * @param  array<string, mixed>  $payment
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Customer $customer, MembershipPlan $plan, Branch $branch, array $payment = ['metodo' => 'efectivo'], array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customer->id,
            'membership_plan_id' => $plan->id,
            'branch_id' => $branch->id,
            'payment' => $payment,
        ], $overrides);
    }

    // ── Contratación con pago ──────────────────────────────

    public function test_contract_records_the_full_payment(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);
        $user = $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertCreated()
            ->assertJsonPath('res', true);

        $membershipId = $response->json('data.id');

        $this->assertSame(1, Payment::count());
        $payment = Payment::firstOrFail();
        $this->assertSame($membershipId, (int) $payment->membership_id);
        $this->assertSame(100.0, (float) $payment->importe);
        $this->assertSame('efectivo', $payment->metodo_pago);
        $this->assertSame($branch->id, (int) $payment->branch_id);
        $this->assertSame($user->id, (int) $payment->recibido_por);
        $this->assertNotNull($payment->fecha_pago);
        $this->assertDatabaseHas('memberships', [
            'id' => $membershipId,
            'precio_final' => 100,
        ]);
    }

    public function test_contract_payment_amount_follows_the_promotion_discount(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null, 'precio' => 200]);
        $promotion = Promotion::factory()->fixed()->create(['valor_descuento' => 50]);
        $promotion->plans()->attach($plan->id);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, ['metodo' => 'efectivo'], [
            'promotion_id' => $promotion->id,
        ]))->assertCreated();

        $payment = Payment::firstOrFail();
        $this->assertSame(150.0, (float) $payment->importe);

        $membership = Membership::firstOrFail();
        $this->assertSame(150.0, (float) $membership->precio_final);
        $this->assertSame((float) $membership->precio_final, (float) $payment->importe);
    }

    public function test_transfer_payment_stores_the_reference(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 120]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'metodo' => 'transferencia',
            'referencia' => 'TRX-9981',
            'observaciones' => 'Transferencia bancaria del cliente',
        ]))->assertCreated();

        $payment = Payment::firstOrFail();
        $this->assertSame('transferencia', $payment->metodo_pago);
        $this->assertSame('TRX-9981', $payment->referencia);
        $this->assertSame('Transferencia bancaria del cliente', $payment->observaciones);
    }

    // ── Validación del pago ────────────────────────────────

    public function test_missing_payment_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', [
            'customer_id' => $customer->id,
            'membership_plan_id' => $plan->id,
            'branch_id' => $branch->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_missing_payment_method_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, []))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment.metodo']);

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_invalid_payment_method_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, ['metodo' => 'cheque']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment.metodo']);

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_client_supplied_amount_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'metodo' => 'efectivo',
            'importe' => 50,
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['payment.importe']);

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
    }

    // ── Integridad financiera ──────────────────────────────

    public function test_zero_price_plan_cannot_be_contracted(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 0]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertStatus(422)
            ->assertJsonPath('res', false)
            ->assertJsonPath('message', 'La membresía no puede contratar con importe cero; debe existir un importe a cobrar.');

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_full_discount_promotion_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null, 'precio' => 100]);
        $promotion = Promotion::factory()->fixed()->create(['valor_descuento' => 100]);
        $promotion->plans()->attach($plan->id);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, ['metodo' => 'efectivo'], [
            'promotion_id' => $promotion->id,
        ]))->assertStatus(422)
            ->assertJsonPath('res', false)
            ->assertJsonPath('message', 'La promoción deja el precio de la membresía en cero; debe existir un importe a cobrar.');

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_payment_failure_rolls_back_the_whole_contract(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'total_sesiones' => 10, 'precio' => 100]);
        $this->actingAsRole('recepcionista', $branch);

        $mock = Mockery::mock(PaymentService::class);
        $mock->shouldReceive('registerForMembership')
            ->once()
            ->andThrow(new PaymentException('Fallo simulado del pago.', 409));
        $this->app->instance(PaymentService::class, $mock);

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false)
            ->assertJsonPath('message', 'Fallo simulado del pago.');

        // No partial records: membership, payment and session credit
        // must all be gone after the rollback.
        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, MembershipSessionMovement::count());
    }

    public function test_contract_requires_the_payments_create_permission(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'precio' => 100]);

        $role = Role::create(['name' => 'contratador-sin-pagos', 'guard_name' => 'web']);
        $role->givePermissionTo(['memberships.create', 'customers.view']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->branches()->attach($branch->id, ['is_default' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertForbidden();

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Payment::count());
    }
}
