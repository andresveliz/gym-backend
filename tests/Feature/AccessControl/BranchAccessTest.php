<?php

namespace Tests\Feature\AccessControl;

use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BranchAccessTest extends TestCase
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

    public function test_user_with_permission_can_list_assigned_branches_only(): void
    {
        $assigned = Branch::factory()->create();
        Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista');
        $user->branches()->attach($assigned->id);

        $this->getJson('/api/v1/branches')
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $assigned->id);
    }

    public function test_only_active_branches_are_listed(): void
    {
        Branch::factory()->create(['status' => 'active']);
        Branch::factory()->inactive()->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/branches')->assertJsonCount(1, 'data.data');
    }

    public function test_list_branches_requires_authentication(): void
    {
        $this->getJson('/api/v1/branches')->assertUnauthorized();
    }

    public function test_list_user_branches(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();
        $target->branches()->attach($branch->id, ['is_default' => true]);

        $this->actingAsRole('recepcionista');

        $this->getJson("/api/v1/users/{$target->id}/branches")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.0.id', $branch->id)
            ->assertJsonPath('data.0.is_default', true);
    }

    public function test_list_user_branches_returns_404_for_missing_user(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/users/999999/branches')
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    public function test_list_user_branches_requires_permission(): void
    {
        $target = User::factory()->create();
        $this->actingAsRole('entrenador');

        $this->getJson("/api/v1/users/{$target->id}/branches")->assertForbidden();
    }

    public function test_super_admin_can_assign_any_branch(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $branch->id,
            'is_default' => true,
        ])->assertOk()->assertJsonPath('res', true);

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branch->id,
            'is_default' => true,
        ]);
    }

    public function test_branch_admin_can_assign_own_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $target = User::factory()->create();

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $ownBranch->id,
        ])->assertOk();

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $ownBranch->id,
        ]);
    }

    public function test_branch_admin_cannot_assign_foreign_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $target = User::factory()->create();

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $foreignBranch->id,
        ])
            ->assertStatus(403)
            ->assertJsonPath('res', false);

        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $foreignBranch->id,
        ]);
    }

    public function test_user_without_permission_cannot_assign_branches(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('recepcionista');

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $branch->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('branch_user', ['user_id' => $target->id]);
    }

    public function test_assigning_nonexistent_branch_is_rejected(): void
    {
        $target = User::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors(['branch_id']);
    }

    public function test_assigning_branch_to_missing_user_returns_404(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/users/999999/branches', [
            'branch_id' => $branch->id,
        ])
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    public function test_duplicate_assignment_does_not_create_second_row(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/users/{$target->id}/branches", ['branch_id' => $branch->id])->assertOk();
        $this->postJson("/api/v1/users/{$target->id}/branches", ['branch_id' => $branch->id])->assertOk();

        $this->assertSame(1, $target->branches()->count());
    }

    public function test_default_branch_flag_moves_to_new_branch(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $branchA->id,
            'is_default' => true,
        ])->assertOk();

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $branchB->id,
            'is_default' => true,
        ])->assertOk();

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branchA->id,
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branchB->id,
            'is_default' => true,
        ]);
    }

    public function test_super_admin_has_global_access_without_any_permissions(): void
    {
        // Strip the role of every permission: only the role name remains.
        Role::findByName('super-admin', 'web')->syncPermissions([]);

        $actor = $this->actingAsRole('super-admin');
        $this->assertSame([], $actor->getAllPermissions()->pluck('name')->all());

        // Global access must come from Gate::before, not from permissions.
        $this->getJson('/api/v1/users')->assertOk();
        $this->getJson('/api/v1/roles')->assertOk();
        $this->getJson('/api/v1/permissions')->assertOk();

        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->postJson('/api/v1/users', [
            'name' => 'Global',
            'email' => 'global@example.com',
            'password' => 'password123',
            'roles' => ['super-admin'],
        ])->assertCreated();

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $branch->id,
        ])->assertOk();
    }

    public function test_admin_general_can_assign_any_branch_without_prior_assignment(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        // admin-general holds no branch_user rows at all.
        $admin = $this->actingAsRole('admin-general');
        $this->assertSame(0, $admin->branches()->count());

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $branch->id,
        ])->assertOk()->assertJsonPath('res', true);

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branch->id,
        ]);
    }

    public function test_admin_general_automatically_accesses_branches_created_later(): void
    {
        $admin = $this->actingAsRole('admin-general');

        // Branch created AFTER the user got the role: no assignment exists.
        $newBranch = Branch::factory()->create();

        $this->assertTrue($admin->canAccessBranch($newBranch->id));

        $target = User::factory()->create();
        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $newBranch->id,
        ])->assertOk();
    }

    public function test_exactly_one_default_branch_after_reassignments(): void
    {
        $branches = Branch::factory()->count(3)->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        foreach ($branches as $branch) {
            $this->postJson("/api/v1/users/{$target->id}/branches", [
                'branch_id' => $branch->id,
                'is_default' => true,
            ])->assertOk();
        }

        $defaults = DB::table('branch_user')
            ->where('user_id', $target->id)
            ->where('is_default', true)
            ->count();

        $this->assertSame(1, $defaults);
        $this->assertSame(3, $target->branches()->count());
    }

    public function test_direct_permission_grants_assignment_on_own_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $actor = User::factory()->create();
        $actor->givePermissionTo('users.assign-branches');
        $actor->branches()->attach($ownBranch->id);
        Sanctum::actingAs($actor);

        $target = User::factory()->create();

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $ownBranch->id,
        ])->assertOk();

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $ownBranch->id,
        ]);
    }

    public function test_direct_permission_still_respects_branch_restriction(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $actor = User::factory()->create();
        $actor->givePermissionTo('users.assign-branches');
        $actor->branches()->attach($ownBranch->id);
        Sanctum::actingAs($actor);

        $target = User::factory()->create();

        // Tampering branch_id with a foreign branch must be rejected.
        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $foreignBranch->id,
        ])
            ->assertStatus(403)
            ->assertJsonPath('res', false);

        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $foreignBranch->id,
        ]);
    }

    public function test_role_inherited_permission_respects_branch_restriction(): void
    {
        // admin-sucursal inherits users.assign-branches through its role;
        // the branch restriction still applies (role-inherited permission).
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $actor = $this->actingAsRole('admin-sucursal');
        $actor->branches()->attach($ownBranch->id);

        $target = User::factory()->create();

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $ownBranch->id,
        ])->assertOk();

        $this->postJson("/api/v1/users/{$target->id}/branches", [
            'branch_id' => $foreignBranch->id,
        ])->assertStatus(403);

        $this->assertSame(1, $target->branches()->count());
    }
}
