<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class AccessControlSeeder extends Seeder
{
    /**
     * Seeds the AccessControl module base data (roles + permissions).
     * Idempotent: safe to run multiple times.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            RolePermissionSeeder::class,
        ]);
    }
}
