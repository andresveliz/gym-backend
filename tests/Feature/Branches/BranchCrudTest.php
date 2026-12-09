<?php

namespace Tests\Feature\Branches;

use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BranchCrudTest extends TestCase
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

    private function actingAsUser(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    // ── List ───────────────────────────────────────────────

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
            ->assertJsonPath('data.data.0.id', $assigned->id)
            ->assertJsonStructure([
                'res',
                'data' => ['data', 'links', 'meta'],
            ]);
    }

    public function test_only_active_branches_are_listed_by_default(): void
    {
        Branch::factory()->create(['status' => 'active']);
        Branch::factory()->inactive()->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/branches')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.meta.total', 1);
    }

    public function test_list_can_filter_by_status(): void
    {
        Branch::factory()->create(['status' => 'active']);
        Branch::factory()->inactive()->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/branches?status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.status', 'inactive');
    }

    public function test_list_can_search_by_name_or_code(): void
    {
        Branch::factory()->create(['name' => 'Alpha Gym', 'code' => 'ALP-001']);
        Branch::factory()->create(['name' => 'Beta Gym', 'code' => 'BET-002']);
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/branches?search=Alpha')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.code', 'ALP-001');

        $this->getJson('/api/v1/branches?search=BET-002')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', 'Beta Gym');
    }

    public function test_list_is_paginated(): void
    {
        Branch::factory()->count(3)->create();
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/branches?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.meta.total', 3)
            ->assertJsonPath('data.meta.per_page', 2)
            ->assertJsonPath('data.meta.last_page', 2);
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/branches')->assertUnauthorized();
    }

    public function test_list_requires_permission(): void
    {
        Branch::factory()->create();
        $this->actingAsUser();

        $this->getJson('/api/v1/branches')->assertForbidden();
    }

    // ── Create ─────────────────────────────────────────────

    public function test_super_admin_can_create_branch(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/branches', [
            'name' => 'Sucursal Norte',
            'code' => 'NOR-001',
            'address' => 'Av. Siempre Viva 742',
            'phone' => '5551234567',
        ])
            ->assertCreated()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.code', 'NOR-001')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('branches', ['code' => 'NOR-001', 'status' => 'active']);
    }

    public function test_admin_general_can_create_branch(): void
    {
        $this->actingAsRole('admin-general');

        $this->postJson('/api/v1/branches', [
            'name' => 'Sucursal Sur',
            'code' => 'SUR-001',
        ])->assertCreated();
    }

    public function test_admin_sucursal_cannot_create_branch(): void
    {
        $this->actingAsRole('admin-sucursal');

        $this->postJson('/api/v1/branches', [
            'name' => 'Sucursal Este',
            'code' => 'EST-001',
        ])->assertForbidden();

        $this->assertDatabaseMissing('branches', ['code' => 'EST-001']);
    }

    public function test_create_requires_name_and_code(): void
    {
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/branches', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'code']);
    }

    public function test_duplicate_code_is_rejected(): void
    {
        Branch::factory()->create(['code' => 'DUP-001']);
        $this->actingAsRole('super-admin');

        $this->postJson('/api/v1/branches', [
            'name' => 'Otra sucursal',
            'code' => 'DUP-001',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    // ── Read ───────────────────────────────────────────────

    public function test_global_role_can_view_any_branch(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->getJson("/api/v1/branches/{$branch->id}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.id', $branch->id)
            ->assertJsonPath('data.code', $branch->code);
    }

    public function test_admin_general_can_view_any_branch_without_assignment(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('admin-general');

        $this->getJson("/api/v1/branches/{$branch->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $branch->id);
    }

    public function test_admin_sucursal_can_view_assigned_branch(): void
    {
        $branch = Branch::factory()->create();
        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($branch->id);

        $this->getJson("/api/v1/branches/{$branch->id}")
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.code', $branch->code);
    }

    public function test_admin_sucursal_cannot_view_foreign_branch(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($own->id);

        $this->getJson("/api/v1/branches/{$foreign->id}")->assertForbidden();
    }

    public function test_recepcionista_can_view_assigned_branch(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista');
        $user->branches()->attach($branch->id);

        $this->getJson("/api/v1/branches/{$branch->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $branch->id);
    }

    public function test_recepcionista_cannot_view_foreign_branch(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $user = $this->actingAsRole('recepcionista');
        $user->branches()->attach($own->id);

        $this->getJson("/api/v1/branches/{$foreign->id}")->assertForbidden();
    }

    public function test_entrenador_can_view_assigned_branch(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('entrenador');
        $user->branches()->attach($branch->id);

        $this->getJson("/api/v1/branches/{$branch->id}")->assertOk();
    }

    public function test_entrenador_cannot_view_foreign_branch(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $user = $this->actingAsRole('entrenador');
        $user->branches()->attach($own->id);

        $this->getJson("/api/v1/branches/{$foreign->id}")->assertForbidden();
    }

    public function test_auditor_can_view_assigned_branch(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->actingAsRole('auditor');
        $user->branches()->attach($branch->id);

        $this->getJson("/api/v1/branches/{$branch->id}")->assertOk();
    }

    public function test_auditor_cannot_view_foreign_branch(): void
    {
        $own = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $user = $this->actingAsRole('auditor');
        $user->branches()->attach($own->id);

        $this->getJson("/api/v1/branches/{$foreign->id}")->assertForbidden();
    }

    public function test_show_requires_branch_view_permission(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsUser();

        $this->getJson("/api/v1/branches/{$branch->id}")->assertForbidden();
    }

    public function test_show_returns_404_for_missing_branch(): void
    {
        $this->actingAsRole('super-admin');

        $this->getJson('/api/v1/branches/999999')
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    // ── Update ─────────────────────────────────────────────

    public function test_super_admin_can_update_branch(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/branches/{$branch->id}", [
            'name' => 'Sucursal Renombrada',
            'code' => $branch->code,
            'phone' => '5559998888',
        ])
            ->assertOk()
            ->assertJsonPath('res', true)
            ->assertJsonPath('data.name', 'Sucursal Renombrada');

        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name' => 'Sucursal Renombrada',
        ]);
    }

    public function test_admin_sucursal_can_update_own_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $this->putJson("/api/v1/branches/{$ownBranch->id}", [
            'name' => 'Propia Actualizada',
            'code' => $ownBranch->code,
        ])->assertOk()->assertJsonPath('data.name', 'Propia Actualizada');
    }

    public function test_admin_sucursal_cannot_update_foreign_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $this->putJson("/api/v1/branches/{$foreignBranch->id}", [
            'name' => 'Manipulada',
            'code' => $foreignBranch->code,
        ])->assertForbidden();

        $this->assertDatabaseHas('branches', [
            'id' => $foreignBranch->id,
            'name' => $foreignBranch->name,
        ]);
    }

    public function test_update_rejects_code_used_by_another_branch(): void
    {
        $branchA = Branch::factory()->create(['code' => 'AAA-001']);
        $branchB = Branch::factory()->create(['code' => 'BBB-002']);
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/branches/{$branchB->id}", [
            'name' => $branchB->name,
            'code' => 'AAA-001',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_update_allows_keeping_own_code(): void
    {
        $branch = Branch::factory()->create(['code' => 'OWN-001']);
        $this->actingAsRole('super-admin');

        $this->putJson("/api/v1/branches/{$branch->id}", [
            'name' => 'Cambio menor',
            'code' => 'OWN-001',
        ])->assertOk();
    }

    public function test_update_requires_permission(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->putJson("/api/v1/branches/{$branch->id}", [
            'name' => 'Sin permiso',
            'code' => $branch->code,
        ])->assertForbidden();
    }

    public function test_update_returns_404_for_missing_branch(): void
    {
        $this->actingAsRole('super-admin');

        $this->putJson('/api/v1/branches/999999', [
            'name' => 'Fantasma',
            'code' => 'GHO-001',
        ])
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    // ── Status ─────────────────────────────────────────────

    public function test_super_admin_can_change_branch_status(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchJson("/api/v1/branches/{$branch->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'status' => 'inactive']);

        $this->patchJson("/api/v1/branches/{$branch->id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_change_status_rejects_invalid_value(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->patchJson("/api/v1/branches/{$branch->id}/status", ['status' => 'otro'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_admin_sucursal_cannot_change_foreign_branch_status(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $this->patchJson("/api/v1/branches/{$foreignBranch->id}/status", ['status' => 'inactive'])
            ->assertForbidden();

        $this->assertDatabaseHas('branches', ['id' => $foreignBranch->id, 'status' => 'active']);
    }

    public function test_change_status_returns_404_for_missing_branch(): void
    {
        $this->actingAsRole('super-admin');

        $this->patchJson('/api/v1/branches/999999/status', ['status' => 'inactive'])
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }

    // ── Delete ─────────────────────────────────────────────

    public function test_super_admin_can_delete_empty_branch(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/branches/{$branch->id}")
            ->assertOk()
            ->assertJsonPath('res', true);

        $this->assertDatabaseMissing('branches', ['id' => $branch->id]);
    }

    public function test_delete_is_blocked_when_users_are_assigned(): void
    {
        $branch = Branch::factory()->create();
        $assigned = User::factory()->create();
        $branch->users()->attach($assigned->id);

        $this->actingAsRole('super-admin');

        $this->deleteJson("/api/v1/branches/{$branch->id}")
            ->assertStatus(409)
            ->assertJsonPath('res', false);

        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
        $this->assertDatabaseHas('branch_user', [
            'user_id' => $assigned->id,
            'branch_id' => $branch->id,
        ]);
    }

    public function test_admin_sucursal_cannot_delete_foreign_branch(): void
    {
        $ownBranch = Branch::factory()->create();
        $foreignBranch = Branch::factory()->create();

        $admin = $this->actingAsRole('admin-sucursal');
        $admin->branches()->attach($ownBranch->id);

        $this->deleteJson("/api/v1/branches/{$foreignBranch->id}")->assertForbidden();

        $this->assertDatabaseHas('branches', ['id' => $foreignBranch->id]);
    }

    public function test_delete_requires_permission(): void
    {
        $branch = Branch::factory()->create();
        $this->actingAsRole('recepcionista');

        $this->deleteJson("/api/v1/branches/{$branch->id}")->assertForbidden();

        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
    }

    public function test_delete_returns_404_for_missing_branch(): void
    {
        $this->actingAsRole('super-admin');

        $this->deleteJson('/api/v1/branches/999999')
            ->assertNotFound()
            ->assertJsonPath('res', false);
    }
}
