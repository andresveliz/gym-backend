<?php

namespace Tests\Feature\AccessControl;

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionTest extends TestCase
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

    public function test_seeded_roles_exist(): void
    {
        foreach (['super-admin', 'admin-general', 'admin-sucursal', 'recepcionista', 'entrenador', 'auditor'] as $role) {
            $this->assertDatabaseHas('roles', ['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_seeded_permissions_are_assigned_to_roles(): void
    {
        $admin = Role::findByName('admin-general', 'web');
        $this->assertTrue($admin->hasPermissionTo('users.create'));

        $entrenador = Role::findByName('entrenador', 'web');
        $this->assertFalse($entrenador->hasPermissionTo('users.create'));
        $this->assertTrue($entrenador->hasPermissionTo('branches.view'));

        $auditor = Role::findByName('auditor', 'web');
        $this->assertTrue($auditor->hasPermissionTo('roles.view'));
        $this->assertFalse($auditor->hasPermissionTo('roles.create'));
    }

    public function test_seeders_are_idempotent(): void
    {
        $this->seed(AccessControlSeeder::class);
        $this->seed(AccessControlSeeder::class);

        $this->assertSame(6, Role::count());
        $this->assertSame(48, Permission::count());
    }

    public function test_branch_permissions_matrix(): void
    {
        $superAdmin = Role::findByName('super-admin', 'web');
        $this->assertTrue($superAdmin->hasPermissionTo('branches.create'));
        $this->assertTrue($superAdmin->hasPermissionTo('branches.update'));
        $this->assertTrue($superAdmin->hasPermissionTo('branches.delete'));

        $branchAdmin = Role::findByName('admin-sucursal', 'web');
        $this->assertTrue($branchAdmin->hasPermissionTo('branches.update'));
        $this->assertFalse($branchAdmin->hasPermissionTo('branches.create'));
        $this->assertFalse($branchAdmin->hasPermissionTo('branches.delete'));

        $recepcionista = Role::findByName('recepcionista', 'web');
        $this->assertFalse($recepcionista->hasPermissionTo('branches.update'));
        $this->assertFalse($recepcionista->hasPermissionTo('branches.delete'));
    }

    public function test_attendance_permissions_matrix(): void
    {
        $superAdmin = Role::findByName('super-admin', 'web');
        $this->assertTrue($superAdmin->hasPermissionTo('attendances.view-all'));

        $general = Role::findByName('admin-general', 'web');
        $this->assertTrue($general->hasPermissionTo('attendances.view'));
        $this->assertTrue($general->hasPermissionTo('attendances.view-all'));
        $this->assertTrue($general->hasPermissionTo('attendances.create-manual'));

        $branchAdmin = Role::findByName('admin-sucursal', 'web');
        $this->assertTrue($branchAdmin->hasPermissionTo('attendances.create'));
        $this->assertFalse($branchAdmin->hasPermissionTo('attendances.view-all'));

        $recepcionista = Role::findByName('recepcionista', 'web');
        $this->assertTrue($recepcionista->hasPermissionTo('attendances.create'));
        $this->assertTrue($recepcionista->hasPermissionTo('attendances.create-manual'));
        $this->assertTrue($recepcionista->hasPermissionTo('attendances.summary'));
        $this->assertFalse($recepcionista->hasPermissionTo('attendances.view-all'));

        $entrenador = Role::findByName('entrenador', 'web');
        $this->assertFalse($entrenador->hasPermissionTo('attendances.view'));
        $this->assertFalse($entrenador->hasPermissionTo('attendances.create'));

        $auditor = Role::findByName('auditor', 'web');
        $this->assertTrue($auditor->hasPermissionTo('attendances.view'));
        $this->assertTrue($auditor->hasPermissionTo('attendances.summary'));
        $this->assertFalse($auditor->hasPermissionTo('attendances.create'));
        $this->assertFalse($auditor->hasPermissionTo('attendances.view-all'));
    }

    public function test_user_with_permission_can_list_roles(): void
    {
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/roles')
            ->assertOk()
            ->assertJsonPath('res', true);
    }

    public function test_user_without_permission_cannot_list_roles(): void
    {
        $this->actingAsRole('entrenador');

        $this->getJson('/api/v1/roles')->assertForbidden();
    }

    public function test_admin_can_create_role_with_permissions(): void
    {
        $this->actingAsRole('admin-general');

        $this->postJson('/api/v1/roles', [
            'name' => 'cajero',
            'permissions' => ['users.view', 'branches.view'],
        ])->assertCreated()->assertJsonPath('res', true);

        $role = Role::findByName('cajero', 'web');
        $this->assertTrue($role->hasPermissionTo('users.view'));
        $this->assertFalse($role->hasPermissionTo('users.create'));
    }

    public function test_user_without_permission_cannot_create_roles(): void
    {
        $this->actingAsRole('auditor');

        $this->postJson('/api/v1/roles', [
            'name' => 'fraudador',
        ])->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'fraudador']);
    }

    public function test_duplicate_role_name_is_rejected(): void
    {
        $this->actingAsRole('admin-general');

        $this->postJson('/api/v1/roles', [
            'name' => 'super-admin',
        ])->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_user_with_permission_can_list_permissions(): void
    {
        $this->actingAsRole('auditor');

        $this->getJson('/api/v1/permissions')
            ->assertOk()
            ->assertJsonPath('res', true);
    }

    public function test_user_without_permission_cannot_list_permissions(): void
    {
        $this->actingAsRole('recepcionista');

        $this->getJson('/api/v1/permissions')->assertForbidden();
    }

    public function test_admin_can_update_role_permissions(): void
    {
        $this->actingAsRole('admin-general');
        $role = Role::findByName('recepcionista', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'permissions' => ['users.view', 'branches.view'],
        ])->assertOk()->assertJsonPath('res', true);

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('users.view'));
        $this->assertTrue($role->hasPermissionTo('branches.view'));
        $this->assertFalse($role->hasPermissionTo('customers.create'));
    }

    public function test_admin_can_rename_role(): void
    {
        $this->actingAsRole('admin-general');
        $role = Role::findByName('entrenador', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'name' => 'coach',
        ])->assertOk()->assertJsonPath('data.name', 'coach');

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'coach']);
    }

    public function test_update_role_without_permissions_key_keeps_permissions(): void
    {
        $this->actingAsRole('admin-general');
        $role = Role::findByName('recepcionista', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'name' => 'recepcion2',
        ])->assertOk();

        $this->assertTrue($role->fresh()->hasPermissionTo('customers.create'));
    }

    public function test_empty_permissions_array_strips_all_permissions(): void
    {
        $this->actingAsRole('admin-general');
        $role = Role::findByName('recepcionista', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'permissions' => [],
        ])->assertOk();

        $this->assertSame(0, $role->fresh()->permissions->count());
    }

    public function test_user_without_permission_cannot_update_roles(): void
    {
        $this->actingAsRole('auditor');
        $role = Role::findByName('recepcionista', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'permissions' => ['sales.void'],
        ])->assertForbidden();

        $this->assertTrue($role->fresh()->hasPermissionTo('customers.create'));
    }

    public function test_non_super_admin_cannot_modify_super_admin_role(): void
    {
        $this->actingAsRole('admin-general');
        $role = Role::findByName('super-admin', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'permissions' => [],
        ])->assertForbidden()->assertJsonPath('res', false);

        $this->assertTrue($role->fresh()->hasPermissionTo('users.create'));
    }

    public function test_super_admin_can_modify_super_admin_role(): void
    {
        $this->actingAsRole('super-admin');
        $role = Role::findByName('super-admin', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'name' => 'super-admin',
            'permissions' => ['users.view'],
        ])->assertOk()->assertJsonPath('res', true);

        $this->assertTrue($role->fresh()->hasPermissionTo('users.view'));
    }

    public function test_duplicate_role_name_is_rejected_on_update(): void
    {
        $this->actingAsRole('admin-general');
        $role = Role::findByName('entrenador', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'name' => 'auditor',
        ])->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_updating_missing_role_returns_404(): void
    {
        $this->actingAsRole('admin-general');

        $this->putJson('/api/v1/roles/999999', [
            'permissions' => [],
        ])->assertStatus(404)->assertJsonPath('res', false);
    }

    public function test_invalid_permission_name_is_rejected_on_update(): void
    {
        $this->actingAsRole('admin-general');
        $role = Role::findByName('entrenador', 'web');

        $this->putJson("/api/v1/roles/{$role->id}", [
            'permissions' => ['no.existe'],
        ])->assertStatus(422)->assertJsonValidationErrors(['permissions.0']);
    }
}
