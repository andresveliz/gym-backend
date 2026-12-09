<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * Idempotent: creates the default permissions if they do not exist.
     */
    public function run(): void
    {
        $permissions = [
            'users.view',
            'users.create',
            'users.assign-branches',
            'roles.view',
            'roles.create',
            'permissions.view',
            'branches.view',
            'branches.create',
            'branches.update',
            'branches.delete',
            'customers.view',
            'customers.create',
            'customers.update',
            'customers.delete',
            'customers.change-status',
            'customers.upload-photo',
            'customers.delete-photo',
            'customers.lookup',
            'membership-plans.view',
            'membership-plans.create',
            'membership-plans.update',
            'membership-plans.change-status',
            'promotions.view',
            'promotions.create',
            'promotions.update',
            'promotions.change-status',
            'memberships.view',
            'memberships.create',
            'memberships.update',
            'memberships.change-status',
            'memberships.sessions.view',
            'memberships.sessions.adjust',
            'attendances.view',
            'attendances.create',
            'attendances.create-manual',
            'attendances.view-all',
            'attendances.summary',
            'payments.view',
            'payments.create',
            'reports.view',
            'settings.update',
            'products.view',
            'products.create',
            'products.update',
            'products.change-status',
            'sales.view',
            'sales.create',
            'sales.void',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
