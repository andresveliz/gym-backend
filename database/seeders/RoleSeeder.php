<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Idempotent: creates the default roles if they do not exist.
     */
    public function run(): void
    {
        $roles = [
            'super-admin',
            'admin-general',
            'admin-sucursal',
            'recepcionista',
            'entrenador',
            'auditor',
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
