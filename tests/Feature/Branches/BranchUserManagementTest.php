<?php

namespace Tests\Feature\Branches;

use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BranchUserManagementTest extends TestCase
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

    // ── List users of a branch ─────────────────────────────

    public function test_list_users_of_branch(): void
    {
        $branch = Branch::factory()->create();
        $ana = User::factory()->create(['name' => 'Ana Perez']);
        $beto = User::factory()->create(['name' => 'Beto Lopez']);
        $branch->users()->attach($ana->id, ['is_default' => true]);
        $branch->users()->attach($beto->id, ['is_default' => false]);

        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/branches/{$branch->id}/users")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $ana->id)
            ->assertJsonPath('data.0.is_default', true)
            ->assertJsonPath('data.1.id', $beto->id)
            ->assertJsonPath('data.1.is_default', false);
    }

    public function test_list_branch_users_returns_empty_array_when_none(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/branches/{$branch->id}/users")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_list_branch_users_requires_users_view(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('entrenador');

        $this->getJson("/api/v1/branches/{$branch->id}/users")->assertForbidden();
    }

    public function test_list_branch_users_denied_for_foreign_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $this->getJson("/api/v1/branches/{$foreignBranch->id}/users")->assertForbidden();
    }

    public function test_list_branch_users_returns_404_for_missing_branch(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/branches/999999/users')
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    // ── Assign user to branch ──────────────────────────────

    public function test_super_admin_can_assign_user_to_branch(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/branches/{$branch->id}/users", [
            'user_id' => $target->id,
            'is_default' => true,
        ])
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $target->id);

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branch->id,
            'is_default' => true,
        ]);
    }

    public function test_branch_admin_can_assign_user_to_own_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $target = User::factory()->create();

        $this->postJson("/api/v1/branches/{$ownBranch->id}/users", [
            'user_id' => $target->id,
        ])->assertOk();

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $ownBranch->id,
        ]);
    }

    public function test_branch_admin_cannot_assign_user_to_foreign_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $target = User::factory()->create();

        $this->postJson("/api/v1/branches/{$foreignBranch->id}/users", [
            'user_id' => $target->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $foreignBranch->id,
        ]);
    }

    public function test_assign_to_inactive_branch_is_rejected(): void
    {
        $inactiveBranch = Branch::factory()->inactive()->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/branches/{$inactiveBranch->id}/users", [
            'user_id' => $target->id,
        ])
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $inactiveBranch->id,
        ]);
    }

    public function test_assign_requires_users_assign_branches_permission(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('recepcionista');

        $this->postJson("/api/v1/branches/{$branch->id}/users", [
            'user_id' => $target->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('branch_user', ['user_id' => $target->id]);
    }

    public function test_assign_nonexistent_user_is_rejected(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/branches/{$branch->id}/users", [
            'user_id' => 999999,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['user_id']);
    }

    public function test_assign_returns_404_for_missing_branch(): void
    {
        $target = User::factory()->create();
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/branches/999999/users', [
            'user_id' => $target->id,
        ])
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    public function test_duplicate_assign_does_not_create_second_row(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->postJson("/api/v1/branches/{$branch->id}/users", ['user_id' => $target->id])->assertOk();
        $this->postJson("/api/v1/branches/{$branch->id}/users", ['user_id' => $target->id])->assertOk();

        $this->assertSame(1, $target->branches()->count());
    }

    // ── Remove user from branch ────────────────────────────

    public function test_remove_user_from_branch(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();
        $branch->users()->attach($target->id, ['is_default' => true]);

        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/branches/{$branch->id}/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('res', true);

        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branch->id,
        ]);
    }

    public function test_remove_returns_404_when_user_is_not_assigned(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();

        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/branches/{$branch->id}/users/{$target->id}")
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    public function test_remove_returns_404_for_missing_branch(): void
    {
        $target = User::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/branches/999999/users/{$target->id}")
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    public function test_remove_returns_404_for_missing_user(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/branches/{$branch->id}/users/999999")
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    public function test_branch_admin_cannot_remove_user_from_foreign_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $target = User::factory()->create();
        $foreignBranch->users()->attach($target->id);

        $this->deleteJson("/api/v1/branches/{$foreignBranch->id}/users/{$target->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $foreignBranch->id,
        ]);
    }

    public function test_remove_requires_users_assign_branches_permission(): void
    {
        $branch = Branch::factory()->create();
        $target = User::factory()->create();
        $branch->users()->attach($target->id);

        $this->actingAsRole('recepcionista');

        $this->deleteJson("/api/v1/branches/{$branch->id}/users/{$target->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branch->id,
        ]);
    }

    public function test_inactive_branch_can_have_users_removed(): void
    {
        $branch = Branch::factory()->inactive()->create();
        $target = User::factory()->create();
        $branch->users()->attach($target->id);

        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/branches/{$branch->id}/users/{$target->id}")
            ->assertOk();

        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $target->id,
            'branch_id' => $branch->id,
        ]);
    }
}
