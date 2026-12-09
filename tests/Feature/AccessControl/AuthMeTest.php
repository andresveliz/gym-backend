<?php

namespace Tests\Feature\AccessControl;

use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthMeTest extends TestCase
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

    public function test_me_returns_effective_permissions_for_branch_role(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista');
        $user->branches()->attach($branch->id);

        $response = $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.is_super_admin', false)
            ->assertJsonCount(1, 'data.roles')
            ->assertJsonPath('data.roles.0', 'recepcionista')
            ->assertJsonCount(1, 'data.branches')
            ->assertJsonPath('data.branches.0.id', $branch->id);

        $permissions = $response->json('data.permissions');
        $this->assertContains('users.view', $permissions);
        $this->assertContains('branches.view', $permissions);
        $this->assertNotContains('branches.create', $permissions);
    }

    public function test_me_returns_every_permission_for_super_admin(): void
    {
        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/auth/me')->assertOk();

        $permissions = $response->json('data.permissions');
        $this->assertContains('branches.delete', $permissions);
        $this->assertContains('attendances.summary', $permissions);
        $this->assertContains('payments.view', $permissions);
        $this->assertContains('payments.create', $permissions);
        $this->assertContains('reports.view', $permissions);
        $this->assertContains('settings.update', $permissions);
        $this->assertContains('products.view', $permissions);
        $this->assertContains('sales.create', $permissions);
        $this->assertContains('sales.void', $permissions);
        $this->assertSame(48, count($permissions));
        $this->assertTrue($response->json('data.is_super_admin'));
    }

    public function test_me_lists_every_branch_for_global_roles_without_assignment(): void
    {
        Branch::factory()->count(2)->create();
        $this->actingAsRole('admin-general');

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonCount(2, 'data.branches');
    }

    public function test_me_scopes_branches_for_branch_scoped_roles(): void
    {
        $assigned = Branch::factory()->create();
        Branch::factory()->create();

        $user = $this->actingAsRole('admin-sucursal');
        $user->branches()->attach($assigned->id);

        $response = $this->getJson('/api/v1/auth/me')->assertOk();

        $this->assertSame(
            [$assigned->id],
            collect($response->json('data.branches'))->pluck('id')->all(),
        );
    }

    public function test_me_reports_super_admin_even_with_stripped_role_permissions(): void
    {
        Role::findByName('super-admin', 'web')->syncPermissions([]);

        $this->actingAsRole('super-admin');

        $response = $this->getJson('/api/v1/auth/me')->assertOk();

        $this->assertTrue($response->json('data.is_super_admin'));
        $this->assertSame([], $response->json('data.permissions'));
    }
}
