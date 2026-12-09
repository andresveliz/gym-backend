<?php

namespace Tests\Feature\AccessControl;

use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MultiBranchScopeTest extends TestCase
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

    // ── GET /branches ──────────────────────────────────────

    public function test_global_roles_list_every_branch(): void
    {
        Branch::factory()->count(2)->create();
        $this->actingAsRole('admin-general');

        $this->getJson('/api/v1/branches')
            ->assertOk()
            ->assertJsonCount(2, 'data.data');
    }

    public function test_branch_scoped_role_lists_only_assigned_branches(): void
    {
        $assigned = Branch::factory()->create();
        Branch::factory()->create();
        $user = $this->actingAsRole('admin-sucursal');
        $user->branches()->attach($assigned->id);

        $this->getJson('/api/v1/branches')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $assigned->id);
    }

    public function test_branch_scoped_role_without_assignment_lists_no_branches(): void
    {
        Branch::factory()->count(2)->create();
        $this->actingAsRole('recepcionista');

        $this->getJson('/api/v1/branches')
            ->assertOk()
            ->assertJsonCount(0, 'data.data')
            ->assertJsonPath('data.meta.total', 0);
    }

    public function test_branch_scope_is_applied_before_search_filters(): void
    {
        $assigned = Branch::factory()->create(['name' => 'Alpha Gym', 'code' => 'ALP-001']);
        Branch::factory()->create(['name' => 'Beta Gym', 'code' => 'BET-002']);
        $user = $this->actingAsRole('recepcionista');
        $user->branches()->attach($assigned->id);

        $this->getJson('/api/v1/branches?search=Beta')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        $this->getJson('/api/v1/branches?search=Alpha')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    // ── GET /users ─────────────────────────────────────────

    public function test_super_admin_lists_every_user(): void
    {
        User::factory()->count(3)->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    public function test_branch_admin_sees_shared_branch_and_unassigned_users_only(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();

        $shared = User::factory()->create();
        $shared->branches()->attach($branchA->id);

        $foreign = User::factory()->create();
        $foreign->branches()->attach($branchB->id);

        $unassigned = User::factory()->create();

        $actor = $this->actingAsRole('admin-sucursal');
        $actor->branches()->attach($branchA->id);

        $ids = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($shared->id));
        $this->assertTrue($ids->contains($unassigned->id));
        $this->assertTrue($ids->contains($actor->id));
        $this->assertFalse($ids->contains($foreign->id));
    }

    public function test_recepcionista_sees_only_users_of_their_branches(): void
    {
        $own = Branch::factory()->create();
        $other = Branch::factory()->create();

        $colleague = User::factory()->create();
        $colleague->branches()->attach($own->id);

        $foreign = User::factory()->create();
        $foreign->branches()->attach($other->id);

        $actor = $this->actingAsRole('recepcionista');
        $actor->branches()->attach($own->id);

        $ids = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($colleague->id));
        $this->assertFalse($ids->contains($foreign->id));
    }
}
