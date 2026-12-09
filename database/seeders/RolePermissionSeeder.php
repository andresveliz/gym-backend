<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Idempotent: assigns the default permissions to each role.
     * Requires RoleSeeder and PermissionSeeder to run first.
     */
    public function run(): void
    {
        $map = [
            'super-admin' => [
                'users.view', 'users.create', 'users.assign-branches',
                'roles.view', 'roles.create',
                'permissions.view',
                'branches.view', 'branches.create', 'branches.update', 'branches.delete',
                'customers.view', 'customers.create', 'customers.update', 'customers.delete',
                'customers.change-status', 'customers.upload-photo', 'customers.delete-photo',
                'customers.lookup',
                'membership-plans.view', 'membership-plans.create', 'membership-plans.update',
                'membership-plans.change-status',
                'promotions.view', 'promotions.create', 'promotions.update',
                'promotions.change-status',
                'memberships.view', 'memberships.create', 'memberships.update',
                'memberships.change-status', 'memberships.sessions.view',
                'memberships.sessions.adjust',
                'attendances.view', 'attendances.create', 'attendances.create-manual',
                'attendances.view-all', 'attendances.summary',
                'payments.view', 'payments.create',
                'reports.view',
                'settings.update',
                'products.view', 'products.create', 'products.update',
                'products.change-status',
                'sales.view', 'sales.create', 'sales.void',
            ],
            'admin-general' => [
                'users.view', 'users.create', 'users.assign-branches',
                'roles.view', 'roles.create',
                'permissions.view',
                'branches.view', 'branches.create', 'branches.update', 'branches.delete',
                'customers.view', 'customers.create', 'customers.update', 'customers.delete',
                'customers.change-status', 'customers.upload-photo', 'customers.delete-photo',
                'customers.lookup',
                'membership-plans.view', 'membership-plans.create', 'membership-plans.update',
                'membership-plans.change-status',
                'promotions.view', 'promotions.create', 'promotions.update',
                'promotions.change-status',
                'memberships.view', 'memberships.create', 'memberships.update',
                'memberships.change-status', 'memberships.sessions.view',
                'memberships.sessions.adjust',
                'attendances.view', 'attendances.create', 'attendances.create-manual',
                'attendances.view-all', 'attendances.summary',
                'payments.view', 'payments.create',
                'reports.view',
                'settings.update',
                'products.view', 'products.create', 'products.update',
                'products.change-status',
                'sales.view', 'sales.create', 'sales.void',
            ],
            'admin-sucursal' => [
                'users.view',
                'users.assign-branches',
                'branches.view',
                'branches.update',
                'customers.view', 'customers.create', 'customers.update', 'customers.delete',
                'customers.change-status', 'customers.upload-photo', 'customers.delete-photo',
                'customers.lookup',
                'membership-plans.view', 'membership-plans.create', 'membership-plans.update',
                'membership-plans.change-status',
                'promotions.view',
                'memberships.view', 'memberships.create', 'memberships.update',
                'memberships.change-status', 'memberships.sessions.view',
                'memberships.sessions.adjust',
                'attendances.view', 'attendances.create', 'attendances.create-manual',
                'attendances.summary',
                'payments.view', 'payments.create',
                'reports.view',
                'settings.update',
                'products.view', 'products.create', 'products.update',
                'products.change-status',
                'sales.view', 'sales.create', 'sales.void',
            ],
            'recepcionista' => [
                'users.view',
                'branches.view',
                'customers.view', 'customers.create',
                'customers.change-status', 'customers.upload-photo', 'customers.delete-photo',
                'customers.lookup',
                'membership-plans.view',
                'promotions.view',
                'memberships.view', 'memberships.create',
                'memberships.change-status',
                'memberships.sessions.view',
                'attendances.view', 'attendances.create', 'attendances.create-manual',
                'attendances.summary',
                'payments.view', 'payments.create',
                'products.view', 'products.create', 'products.update',
                'products.change-status',
                'sales.view', 'sales.create',
            ],
            'entrenador' => [
                'branches.view',
            ],
            'auditor' => [
                'users.view',
                'roles.view',
                'permissions.view',
                'branches.view',
                'customers.view',
                'customers.lookup',
                'membership-plans.view',
                'promotions.view',
                'memberships.view',
                'attendances.view',
                'attendances.summary',
                'payments.view',
                'reports.view',
                'products.view',
                'sales.view',
            ],
        ];

        foreach ($map as $roleName => $permissionNames) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $permissions = Permission::whereIn('name', $permissionNames)
                ->where('guard_name', 'web')
                ->get();

            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
