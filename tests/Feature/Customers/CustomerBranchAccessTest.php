<?php

namespace Tests\Feature\Customers;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerBranchAccessTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;

    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);

        $this->branchA = Branch::factory()->create(['name' => 'Sucursal A']);
        $this->branchB = Branch::factory()->create(['name' => 'Sucursal B']);
    }

    private function actingAsRole(string $role, ?Branch $branch = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        if ($branch) {
            $user->branches()->attach($branch->id);
        }

        Sanctum::actingAs($user);

        return $user;
    }

    // ── Listado ────────────────────────────────────────────

    public function test_admin_sucursal_only_lists_customers_of_his_branches(): void
    {
        Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        Customer::factory()->create(['registro_branch_id' => $this->branchB->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.registro_branch_id', $this->branchA->id);
    }

    public function test_user_without_branches_sees_no_customers(): void
    {
        Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        $this->actingAsRole('recepcionista');

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonCount(0, 'data.data')
            ->assertJsonPath('data.meta.total', 0);
    }

    public function test_admin_general_sees_customers_of_every_branch(): void
    {
        Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        Customer::factory()->create(['registro_branch_id' => $this->branchB->id]);
        // admin-general has global branch access: no pivot rows needed.
        $this->actingAsRole('admin-general');

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonCount(2, 'data.data');
    }

    public function test_super_admin_sees_customers_of_every_branch(): void
    {
        Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        Customer::factory()->create(['registro_branch_id' => $this->branchB->id]);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonCount(2, 'data.data');
    }

    // ── Detalle ────────────────────────────────────────────

    public function test_admin_sucursal_cannot_view_a_customer_of_another_branch(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchB->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->getJson("/api/v1/customers/{$customer->id}")->assertForbidden();
    }

    public function test_admin_sucursal_can_view_a_customer_of_his_branch(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->getJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id);
    }

    // ── Registro ───────────────────────────────────────────

    public function test_admin_sucursal_can_register_in_his_branch(): void
    {
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->postJson('/api/v1/customers', [
            'registro_branch_id' => $this->branchA->id,
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'ci' => '6543210',
            'celular' => '70000001',
        ])->assertCreated()->assertJsonPath('data.registro_branch_id', $this->branchA->id);
    }

    public function test_admin_sucursal_cannot_register_in_another_branch(): void
    {
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->postJson('/api/v1/customers', [
            'registro_branch_id' => $this->branchB->id,
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'ci' => '6543213',
            'celular' => '70000001',
        ])
            ->assertForbidden()
            ->assertJsonPath('res', false);

        $this->assertDatabaseMissing('customers', ['nombres' => 'Ana']);
    }

    public function test_admin_general_can_register_in_any_branch(): void
    {
        $this->actingAsRole('admin-general');

        $this->postJson('/api/v1/customers', [
            'registro_branch_id' => $this->branchB->id,
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'celular' => '70000001',
            'ci' => '6543211',
        ])->assertCreated();
    }

    // ── Actualización ──────────────────────────────────────

    public function test_admin_sucursal_cannot_move_a_customer_to_another_branch(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'registro_branch_id' => $this->branchB->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'registro_branch_id' => $this->branchA->id,
        ]);
    }

    public function test_admin_sucursal_can_update_his_own_customer(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'nombres' => 'Actualizado',
        ])->assertOk()->assertJsonPath('data.nombres', 'Actualizado');
    }

    public function test_admin_sucursal_cannot_update_a_customer_of_another_branch(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchB->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'nombres' => 'Hackeado',
        ])->assertForbidden();
    }

    // ── Estado, fotos y borrado ────────────────────────────

    public function test_admin_sucursal_cannot_change_status_of_another_branch_customer(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchB->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->patchJson("/api/v1/customers/{$customer->id}/status", [
            'estado' => 'inactive',
        ])->assertForbidden();
    }

    public function test_admin_sucursal_cannot_delete_another_branch_customer(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchB->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertForbidden();

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'deleted_at' => null]);
    }

    public function test_admin_sucursal_can_delete_his_own_customer(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertOk();
        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    // ── Manipulación de registro_branch_id ─────────────────

    public function test_registration_branch_id_is_validated_against_existing_branches(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/customers', [
            'registro_branch_id' => 999999,
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'ci' => '6543212',
            'celular' => '70000001',
        ])->assertStatus(422)->assertJsonValidationErrors(['registro_branch_id']);
    }

    public function test_cannot_forgive_branch_access_by_sending_it_on_update(): void
    {
        $customer = Customer::factory()->create(['registro_branch_id' => $this->branchA->id]);
        $this->actingAsRole('admin-sucursal', $this->branchA);

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'registro_branch_id' => $this->branchB->id,
        ])->assertForbidden();

        $customer->refresh();
        $this->assertSame($this->branchA->id, $customer->registro_branch_id);
    }

    public function test_recepcionista_without_branch_assignment_sees_nothing_and_cannot_register(): void
    {
        $this->actingAsRole('recepcionista');

        $this->getJson('/api/v1/customers')->assertOk()->assertJsonCount(0, 'data.data');

        $this->postJson('/api/v1/customers', [
            'registro_branch_id' => $this->branchA->id,
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'ci' => '6543214',
            'celular' => '70000001',
        ])->assertForbidden();
    }
}
