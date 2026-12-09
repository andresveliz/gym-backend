<?php

namespace Tests\Feature\Customers;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_can_look_up_a_customer_by_exact_code(): void
    {
        $customer = Customer::factory()->create(['codigo' => '100042']);
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/customers/code/100042')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.codigo', '100042')
            ->assertJsonPath('data.nombres', $customer->nombres);
    }

    public function test_lookup_returns_a_minimal_payload_without_personal_data(): void
    {
        Customer::factory()->create([
            'codigo' => '100043',
            'ci' => '1234567',
            'celular' => '70000001',
            'notas' => 'Dato sensible',
        ]);
        $this->actingAsRole('auditor');

        $response = $this->getJson('/api/v1/customers/code/100043')->assertOk();

        $this->assertEqualsCanonicalizing(
            ['id', 'codigo', 'nombres', 'apellidos', 'estado', 'registro_branch_id'],
            array_keys($response->json('data')),
        );

        $response
            ->assertJsonMissingPath('data.ci')
            ->assertJsonMissingPath('data.celular')
            ->assertJsonMissingPath('data.notas')
            ->assertJsonMissingPath('data.fotografia')
            ->assertJsonMissingPath('data.fecha_nacimiento')
            ->assertJsonMissingPath('data.genero');
    }

    public function test_lookup_works_for_customers_of_any_branch(): void
    {
        $otherBranch = Branch::factory()->create();
        Customer::factory()->create([
            'codigo' => '100044',
            'registro_branch_id' => $otherBranch->id,
        ]);

        // auditor is not assigned to any branch: the lookup is global
        // so future attendance check-ins work across branches.
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/customers/code/100044')
            ->assertOk()
            ->assertJsonPath('data.codigo', '100044');
    }

    public function test_unknown_code_returns_404(): void
    {
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/customers/code/999999')->assertNotFound();
    }

    public function test_non_numeric_code_is_rejected(): void
    {
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/customers/code/abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_deleted_customer_is_not_returned_by_lookup(): void
    {
        $customer = Customer::factory()->create(['codigo' => '100045']);
        $customer->delete();
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/customers/code/100045')->assertNotFound();
    }

    public function test_inactive_customer_is_returned_with_estado(): void
    {
        Customer::factory()->inactive()->create(['codigo' => '100046']);
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/customers/code/100046')
            ->assertOk()
            ->assertJsonPath('data.estado', 'inactive');
    }

    // ── Autorización específica ────────────────────────────

    public function test_lookup_requires_the_dedicated_permission(): void
    {
        Customer::factory()->create(['codigo' => '100047']);

        $user = User::factory()->create();
        $user->givePermissionTo('customers.lookup');
        Sanctum::actingAs($user->fresh());

        $this->getJson('/api/v1/customers/code/100047')->assertOk();
    }

    public function test_lookup_permission_is_independent_from_customers_view(): void
    {
        Customer::factory()->create(['codigo' => '100048']);

        $user = User::factory()->create();
        $user->givePermissionTo('customers.lookup');
        Sanctum::actingAs($user->fresh());

        // Has lookup but not view: code lookup works, full list does not.
        $this->assertTrue($user->fresh()->can('customers.lookup'));
        $this->assertFalse($user->fresh()->can('customers.view'));

        $this->getJson('/api/v1/customers/code/100048')->assertOk();
        $this->getJson('/api/v1/customers')->assertForbidden();
    }

    public function test_users_with_view_but_without_lookup_cannot_use_the_endpoint(): void
    {
        Customer::factory()->create(['codigo' => '100049']);

        $user = User::factory()->create();
        $user->givePermissionTo('customers.view');
        Sanctum::actingAs($user->fresh());

        $this->getJson('/api/v1/customers/code/100049')->assertForbidden();
    }

    public function test_entrenador_cannot_use_the_lookup(): void
    {
        Customer::factory()->create(['codigo' => '100050']);
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/customers/code/100050')->assertForbidden();
    }

    public function test_seeded_roles_have_the_lookup_permission_matrix(): void
    {
        $this->assertNotNull(Permission::findByName('customers.lookup', 'web'));

        foreach (['super-admin', 'admin-general', 'admin-sucursal', 'recepcionista', 'auditor'] as $role) {
            $this->assertTrue(
                Role::findByName($role, 'web')->hasPermissionTo('customers.lookup'),
                "El rol {$role} debería tener customers.lookup.",
            );
        }

        $this->assertFalse(
            Role::findByName('entrenador', 'web')->hasPermissionTo('customers.lookup'),
        );
    }
}
