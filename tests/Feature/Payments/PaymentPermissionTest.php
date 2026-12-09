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

class PaymentPermissionTest extends TestCase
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

    private function paymentFor(Branch $branch): Payment
    {
        $membership = Membership::factory()->create(['branch_id' => $branch->id]);

        return Payment::factory()->create([
            'membership_id' => $membership->id,
            'branch_id' => $branch->id,
            'importe' => (float) $membership->precio_final,
        ]);
    }

    // ── Permisos ───────────────────────────────────────────

    public function test_auditor_can_view_payments(): void
    {
        $branch = Branch::factory()->create();
        $payment = $this->paymentFor($branch);
        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $this->getJson("/api/v1/payments/{$payment->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $payment->id);
    }

    public function test_entrenador_cannot_view_payments(): void
    {
        $branch = Branch::factory()->create();
        $payment = $this->paymentFor($branch);
        $this->actingAsRole('entrenador', $branch);

        $this->getJson('/api/v1/payments')->assertForbidden();
        $this->getJson("/api/v1/payments/{$payment->id}")->assertForbidden();
        $this->getJson("/api/v1/memberships/{$payment->membership_id}/payments")->assertForbidden();
    }

    public function test_recepcionista_can_view_payments(): void
    {
        $branch = Branch::factory()->create();
        $this->paymentFor($branch);
        $this->actingAsRole('recepcionista', $branch);

        $this->getJson('/api/v1/payments')->assertOk()->assertJsonCount(1, 'data.data');
    }

    // ── Multisucursal / IDOR ───────────────────────────────

    public function test_branch_admin_cannot_view_payments_of_another_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $foreign = $this->paymentFor($other);
        $this->paymentFor($own);
        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.branch_id', $own->id);

        $this->getJson("/api/v1/payments/{$foreign->id}")->assertForbidden();
    }

    public function test_membership_payments_endpoint_respects_branch_access(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $foreign = $this->paymentFor($other);
        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/memberships/{$foreign->membership_id}/payments")
            ->assertForbidden();
    }

    public function test_customer_payments_endpoint_respects_branch_access(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $foreignCustomer = Customer::factory()->create(['registro_branch_id' => $other->id]);
        $membership = Membership::factory()->create([
            'branch_id' => $other->id,
            'customer_id' => $foreignCustomer->id,
        ]);
        Payment::factory()->create([
            'membership_id' => $membership->id,
            'branch_id' => $other->id,
            'importe' => (float) $membership->precio_final,
        ]);
        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/customers/{$foreignCustomer->id}/payments")
            ->assertForbidden();
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/payments')->assertUnauthorized();
        $this->getJson('/api/v1/payments/1')->assertUnauthorized();
    }
}
