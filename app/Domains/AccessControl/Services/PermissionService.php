<?php

namespace App\Domains\AccessControl\Services;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

class PermissionService
{
    public function list(): Collection
    {
        return Permission::orderBy('name')->get();
    }
}
