<?php

namespace Tests\Feature\Memberships;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MembershipListingTest extends TestCase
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

    // ── Listado ────────────────────────────────────────────

    public function test_list_is_scoped_to_accessible_branches(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();

        Membership::factory()->create(['branch_id' => $branch->id]);
        Membership::factory()->create(['branch_id' => $other->id]);

        $this->actingAsRole('recepcionista', $branch);

        $this->getJson('/api/v1/memberships')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.branch_id', $branch->id);
    }

    public function test_super_admin_sees_memberships_of_every_branch(): void
    {
        Membership::factory()->count(3)->create();

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/memberships')
            ->assertOk()
            ->assertJsonCount(3, 'data.data');
    }

    public function test_list_can_filter_by_estado(): void
    {
        Membership::factory()->create(['estado' => 'activo']);
        Membership::factory()->cancelled()->create(['estado' => 'cancelado']);

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/memberships?estado=cancelado')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.estado', 'cancelado');
    }

    public function test_list_can_filter_by_customer(): void
    {
        $target = Customer::factory()->create();
        Membership::factory()->create(['customer_id' => $target->id]);
        Membership::factory()->create();

        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/memberships?customer_id={$target->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.customer_id', $target->id);
    }

    public function test_list_searches_by_customer_name(): void
    {
        $customer = Customer::factory()->create([
            'nombres' => 'Rosalba',
            'apellidos' => 'Quispe',
        ]);
        Membership::factory()->create(['customer_id' => $customer->id]);
        Membership::factory()->create();

        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/memberships?search=Rosalba')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.customer.nombres', 'Rosalba');
    }

    public function test_list_requires_memberships_permission(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/memberships')->assertForbidden();
    }

    public function test_auditor_can_list_memberships(): void
    {
        $branch = Branch::factory()->create();
        Membership::factory()->create(['branch_id' => $branch->id]);
        $this->actingAsRole('auditor', $branch);

        $this->getJson('/api/v1/memberships')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    public function test_missing_membership_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/memberships/999999')->assertNotFound();
    }

    public function test_membership_detail_is_scoped_by_branch(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $membership = Membership::factory()->create(['branch_id' => $other->id]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/memberships/{$membership->id}")->assertForbidden();
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/memberships')->assertUnauthorized();
    }

    // ── Historial por cliente ──────────────────────────────

    public function test_customer_history_returns_its_memberships(): void
    {
        $branch = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);
        Membership::factory()->create(['customer_id' => $customer->id, 'branch_id' => $branch->id]);
        Membership::factory()->create();

        $this->actingAsRole('recepcionista', $branch);

        $this->getJson("/api/v1/customers/{$customer->id}/memberships")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.customer_id', $customer->id);
    }

    public function test_history_is_scoped_to_accessible_branches(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $branch->id]);

        Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
        ]);
        Membership::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $other->id,
        ]);

        $this->actingAsRole('recepcionista', $branch);

        $this->getJson("/api/v1/customers/{$customer->id}/memberships")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.branch_id', $branch->id);
    }

    public function test_entrenador_cannot_see_membership_history(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('entrenador');

        $this->getJson("/api/v1/customers/{$customer->id}/memberships")
            ->assertForbidden();
    }

    public function test_history_of_another_branch_customer_is_forbidden(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();
        $customer = Customer::factory()->create(['registro_branch_id' => $other->id]);

        $this->actingAsRole('admin-sucursal', $own);

        $this->getJson("/api/v1/customers/{$customer->id}/memberships")
            ->assertForbidden();
    }

    public function test_history_of_missing_customer_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/999999/memberships')->assertNotFound();
    }
}
