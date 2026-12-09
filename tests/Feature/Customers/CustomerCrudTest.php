<?php

namespace Tests\Feature\Customers;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerCrudTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function validPayload(Branch $branch): array
    {
        return [
            'registro_branch_id' => $branch->id,
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'ci' => '1234567',
            'celular' => '70000001',
            'fecha_nacimiento' => '1995-05-10',
            'genero' => 'female',
            'notas' => 'Cliente nuevo',
        ];
    }

    // ── Registro ───────────────────────────────────────────

    public function test_super_admin_can_register_a_customer(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/customers', $this->validPayload($branch))
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.nombres', 'Ana')
            ->assertJsonPath('data.apellidos', 'Pérez')
            ->assertJsonPath('data.estado', 'active')
            ->assertJsonPath('data.registro_branch_id', $branch->id);

        $this->assertDatabaseHas('customers', [
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'registro_branch_id' => $branch->id,
            'estado' => 'active',
        ]);
    }

    public function test_registration_uses_the_ci_as_codigo(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $response = $this->postJson('/api/v1/customers', $this->validPayload($branch))
            ->assertCreated();

        $this->assertSame('1234567', $response->json('data.codigo'));
        $this->assertSame('1234567', $response->json('data.ci'));
    }

    public function test_client_codes_are_unique_across_registrations(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $first = $this->postJson('/api/v1/customers', $this->validPayload($branch))
            ->assertCreated()
            ->json('data.codigo');

        $second = $this->postJson('/api/v1/customers', [
            ...$this->validPayload($branch),
            'ci' => '7654321',
        ])->assertCreated()->json('data.codigo');

        $this->assertNotSame($first, $second);
        $this->assertSame(2, Customer::count());
    }

    public function test_codigo_cannot_be_sent_by_the_client(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $response = $this->postJson('/api/v1/customers', [
            ...$this->validPayload($branch),
            'codigo' => '999999',
        ])->assertCreated();

        $this->assertSame('1234567', $response->json('data.codigo'));
    }

    public function test_ci_is_required_on_registration(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload($branch);
        unset($payload['ci']);

        $this->postJson('/api/v1/customers', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ci']);

        $payload['ci'] = null;

        $this->postJson('/api/v1/customers', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ci']);

        $this->assertSame(0, Customer::count());
    }

    // ── Validaciones ───────────────────────────────────────

    public function test_registration_requires_basic_fields(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/customers', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'registro_branch_id',
                'nombres',
                'apellidos',
                'ci',
                'celular',
            ]);
    }

    public function test_registration_rejects_invalid_genero(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/customers', [
            ...$this->validPayload($branch),
            'genero' => 'robot',
        ])->assertStatus(422)->assertJsonValidationErrors(['genero']);
    }

    public function test_registration_rejects_nonexistent_branch(): void
    {
        $this->actingAsRole('super-admin');

        $payload = $this->validPayload(Branch::factory()->create());
        $payload['registro_branch_id'] = 999999;

        $this->postJson('/api/v1/customers', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['registro_branch_id']);
    }

    public function test_duplicate_ci_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        Customer::factory()->create(['ci' => '1112223']);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/customers', [
            ...$this->validPayload($branch),
            'ci' => '1112223',
        ])->assertStatus(422)->assertJsonValidationErrors(['ci']);
    }

    // ── Detalle ────────────────────────────────────────────

    public function test_can_show_a_customer(): void
    {
        $customer = Customer::factory()->create(['nombres' => 'María']);
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.nombres', 'María')
            ->assertJsonPath('data.registration_branch.id', $customer->registro_branch_id);
    }

    public function test_missing_customer_returns_404(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers/999999')->assertNotFound();
    }

    // ── Actualización ──────────────────────────────────────

    public function test_can_update_a_customer(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'nombres' => 'Carlos',
            'celular' => '71111111',
        ])
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.nombres', 'Carlos');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'nombres' => 'Carlos',
            'celular' => '71111111',
        ]);
    }

    public function test_update_cannot_change_codigo(): void
    {
        $customer = Customer::factory()->create(['codigo' => '100050', 'ci' => '100050']);
        $this->actingAsRole('super-admin');

        $response = $this->putJson("/api/v1/customers/{$customer->id}", [
            'nombres' => 'Ana',
            'codigo' => '999999',
        ])->assertOk();

        $this->assertSame('100050', $response->json('data.codigo'));
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'codigo' => '100050',
        ]);
    }

    public function test_update_rejects_duplicate_ci(): void
    {
        Customer::factory()->create(['ci' => '5556667']);
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'ci' => '5556667',
        ])->assertStatus(422)->assertJsonValidationErrors(['ci']);
    }

    public function test_update_rejects_null_ci(): void
    {
        $customer = Customer::factory()->create(['ci' => '8889990', 'codigo' => '8889990']);
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'ci' => null,
            'nombres' => 'Pedro',
        ])->assertStatus(422)->assertJsonValidationErrors(['ci']);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'ci' => '8889990',
            'codigo' => '8889990',
        ]);
    }

    public function test_update_ci_also_updates_codigo(): void
    {
        $customer = Customer::factory()->create(['ci' => '7776665', 'codigo' => '7776665']);
        $this->actingAsRole('super-admin');

        $response = $this->putJson("/api/v1/customers/{$customer->id}", [
            'ci' => '7776666',
        ])->assertOk();

        $this->assertSame('7776666', $response->json('data.codigo'));
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'codigo' => '7776666',
            'ci' => '7776666',
        ]);
    }

    // ── Estado ─────────────────────────────────────────────

    public function test_can_change_customer_status(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchJson("/api/v1/customers/{$customer->id}/status", [
            'estado' => 'inactive',
        ])
            ->assertOk()
            ->assertJsonPath('data.estado', 'inactive');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'estado' => 'inactive',
        ]);
    }

    public function test_status_change_rejects_invalid_value(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchJson("/api/v1/customers/{$customer->id}/status", [
            'estado' => 'bloqueado',
        ])->assertStatus(422)->assertJsonValidationErrors(['estado']);
    }

    public function test_inactive_customers_can_be_filtered_in_the_list(): void
    {
        Customer::factory()->create(['estado' => 'active']);
        Customer::factory()->inactive()->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/customers?status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.estado', 'inactive');
    }

    // ── Borrado lógico ─────────────────────────────────────

    public function test_can_logically_delete_a_customer(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('res', true);

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_deleted_customer_is_hidden_from_ordinary_queries(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertOk();

        $this->getJson("/api/v1/customers/{$customer->id}")->assertNotFound();

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');
    }

    public function test_deleted_customer_cannot_be_updated(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertOk();

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'nombres' => 'Hacker',
        ])->assertNotFound();

        $this->assertDatabaseMissing('customers', ['nombres' => 'Hacker']);
    }

    public function test_deleted_customer_cannot_be_deleted_twice(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertOk();
        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertNotFound();
    }

    // ── Permisos ───────────────────────────────────────────

    public function test_user_without_permission_cannot_list_customers(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/customers')->assertForbidden();
    }

    public function test_user_without_permission_cannot_register_customers(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('entrenador');

        $this->postJson('/api/v1/customers', $this->validPayload($branch))
            ->assertForbidden();

        $this->assertDatabaseMissing('customers', ['nombres' => 'Ana']);
    }

    public function test_user_without_permission_cannot_update_customers(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'nombres' => 'Hackeado',
        ])->assertForbidden();
    }

    public function test_user_without_permission_cannot_delete_customers(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertForbidden();

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'deleted_at' => null]);
    }

    public function test_user_without_permission_cannot_change_status(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAsRole('entrenador');

        $this->patchJson("/api/v1/customers/{$customer->id}/status", [
            'estado' => 'inactive',
        ])->assertForbidden();
    }

    public function test_recepcionista_can_register_and_change_status_but_not_delete(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista');
        $user->branches()->attach($branch->id);

        $customer = $this->postJson('/api/v1/customers', $this->validPayload($branch))
            ->assertCreated()
            ->json('data');

        $this->patchJson("/api/v1/customers/{$customer['id']}/status", [
            'estado' => 'inactive',
        ])->assertOk();

        $this->deleteJson("/api/v1/customers/{$customer['id']}")->assertForbidden();
    }
}
