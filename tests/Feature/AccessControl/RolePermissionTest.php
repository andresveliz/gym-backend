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
}
