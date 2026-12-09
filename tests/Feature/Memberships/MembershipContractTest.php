<?php

namespace Tests\Feature\Memberships;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\MembershipSessionMovement;
use App\Domains\Memberships\Models\Promotion;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MembershipContractTest extends TestCase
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Customer $customer, MembershipPlan $plan, Branch $branch, array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customer->id,
            'membership_plan_id' => $plan->id,
            'branch_id' => $branch->id,
            'payment' => ['metodo' => 'efectivo'],
        ], $overrides);
    }

    // ── Contratación exitosa ───────────────────────────────

    public function test_session_plan_contract_creates_snapshots_and_initial_credit(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null, 'total_sesiones' => 10, 'precio' => 100]);
        $user = $this->actingAsRole('recepcionista', $branch);

        $response = $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.estado', 'activo')
            ->assertJsonPath('data.total_sesiones_snapshot', 10)
            ->assertJsonPath('data.precio_original', 100)
            ->assertJsonPath('data.precio_final', 100)
            ->assertJsonPath('data.created_by', $user->id);

        $membershipId = $response->json('data.id');
        $this->assertSame(10, (int) MembershipSessionMovement::where('membership_id', $membershipId)->sum('cantidad'));
    }

    public function test_time_plan_contract_computes_end_date_from_duration(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null, 'dias_duracion' => 30]);
        $this->actingAsRole('super-admin');

        $inicio = now('America/La_Paz')->toDateString();
        $esperado = now('America/La_Paz')->addDays(30)->toDateString();

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertCreated()
            ->assertJsonPath('data.fecha_inicio', $inicio)
            ->assertJsonPath('data.fecha_fin', $esperado)
            ->assertJsonPath('data.total_sesiones_snapshot', null);

        $this->assertSame(0, MembershipSessionMovement::count());
    }

    public function test_contract_without_duration_leaves_end_date_null(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create([
            'branch_id' => null,
            'tipo_membresia' => 'por_sesion',
            'dias_duracion' => null,
            'total_sesiones' => 8,
        ]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertCreated()
            ->assertJsonPath('data.fecha_fin', null);
    }

    public function test_session_plan_with_duration_computes_end_date_and_credit(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create([
            'branch_id' => null,
            'tipo_membresia' => 'por_sesion',
            'dias_duracion' => 30,
            'total_sesiones' => 15,
            'precio' => 100,
        ]);
        $this->actingAsRole('super-admin');

        $inicio = now('America/La_Paz')->toDateString();
        $esperado = now('America/La_Paz')->addDays(30)->toDateString();

        $response = $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertCreated()
            ->assertJsonPath('data.fecha_inicio', $inicio)
            ->assertJsonPath('data.fecha_fin', $esperado)
            ->assertJsonPath('data.dias_duracion_snapshot', 30)
            ->assertJsonPath('data.total_sesiones_snapshot', 15);

        $membershipId = $response->json('data.id');
        $this->assertSame(15, (int) MembershipSessionMovement::where('membership_id', $membershipId)->sum('cantidad'));
    }

    public function test_future_start_date_creates_a_pending_membership(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null, 'dias_duracion' => 30]);
        $this->actingAsRole('super-admin');

        $futuro = now('America/La_Paz')->addDays(5)->toDateString();
        $esperado = now('America/La_Paz')->addDays(35)->toDateString();

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'fecha_inicio' => $futuro,
        ]))->assertCreated()
            ->assertJsonPath('data.estado', 'pendiente')
            ->assertJsonPath('data.fecha_inicio', $futuro)
            ->assertJsonPath('data.fecha_fin', $esperado);
    }

    // ── Promociones ────────────────────────────────────────

    public function test_percentage_promotion_reduces_the_final_price(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null, 'precio' => 200]);
        $promotion = Promotion::factory()->create(['valor_descuento' => 15]);
        $promotion->plans()->attach($plan->id);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'promotion_id' => $promotion->id,
        ]))->assertCreated()
            ->assertJsonPath('data.promotion_id', $promotion->id)
            ->assertJsonPath('data.cantidad_descuento', 30)
            ->assertJsonPath('data.precio_final', 170);
    }

    public function test_fixed_promotion_reduces_the_final_price(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null, 'precio' => 200]);
        $promotion = Promotion::factory()->fixed()->create(['valor_descuento' => 50]);
        $promotion->plans()->attach($plan->id);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'promotion_id' => $promotion->id,
        ]))->assertCreated()
            ->assertJsonPath('data.cantidad_descuento', 50)
            ->assertJsonPath('data.precio_final', 150);
    }

    public function test_promotion_not_linked_to_the_plan_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null]);
        $promotion = Promotion::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'promotion_id' => $promotion->id,
        ]))->assertStatus(422)->assertJsonPath('res', false);
    }

    public function test_expired_promotion_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null]);
        $promotion = Promotion::factory()->expired()->create();
        $promotion->plans()->attach($plan->id);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'promotion_id' => $promotion->id,
        ]))->assertStatus(409)->assertJsonPath('res', false);
    }

    public function test_unknown_promotion_is_rejected_by_validation(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->time()->create(['branch_id' => null]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch, [
            'promotion_id' => 999999,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['promotion_id']);
    }

    // ── Reglas de negocio ──────────────────────────────────

    public function test_inactive_plan_cannot_be_contracted(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->inactive()->create(['branch_id' => null]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertSame(0, Membership::count());
    }

    public function test_plan_of_another_branch_cannot_be_contracted_here(): void
    {
        $contract = Branch::factory()->create();
        $planBranch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $contract->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => $planBranch->id]);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $contract))
            ->assertStatus(409)
            ->assertJsonPath('res', false);
    }

    public function test_contracting_at_an_inaccessible_branch_is_forbidden(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $other->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null]);
        $this->actingAsRole('admin-sucursal', $own);

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $other))
            ->assertForbidden();

        $this->assertSame(0, Membership::count());
    }

    public function test_contracting_for_a_customer_of_another_branch_is_forbidden(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $other->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => $own->id]);
        $this->actingAsRole('admin-sucursal', $own);

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $own))
            ->assertForbidden();
    }

    public function test_entrenador_cannot_contract_memberships(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null]);
        $this->actingAsRole('entrenador');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertForbidden();
    }

    public function test_missing_required_fields_are_rejected(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'membership_plan_id', 'branch_id']);
    }

    public function test_soft_deleted_plan_cannot_be_contracted(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        $plan = MembershipPlan::factory()->create(['branch_id' => null]);
        $plan->delete();
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/memberships', $this->payload($customer, $plan, $branch))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership_plan_id']);
    }

    public function test_contracting_requires_authentication(): void
    {
        $this->postJson('/api/v1/memberships', [])->assertUnauthorized();
    }
}
