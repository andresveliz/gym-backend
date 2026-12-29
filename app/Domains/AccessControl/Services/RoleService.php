<?php

namespace App\Domains\AccessControl\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

class RoleService
{
    public function list(): Collection
    {
        return Role::with('permissions')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array{name: string, permissions?: array<int, string>}  $data
     */
    public function create(array $data): Role
    {
        Log::info('API: Crear rol', ['name' => $data['name']]);

        return DB::transaction(function () use ($data) {
            $role = Role::create([
                'name' => $data['name'],
                'guard_name' => 'web',
            ]);

            if (! empty($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            return $role->fresh('permissions');
        });
    }

    /**
     * Updates the role name and/or syncs its permissions (full replacement
     * when the `permissions` key is present; untouched when absent).
     *
     * @param  array{name?: string, permissions?: array<int, string>}  $data
     *
     * @throws AccessControlException
     */
    public function update(Role $role, array $data, User $actor): Role
    {
        if ($role->name === 'super-admin' && ! $actor->isSuperAdmin()) {
            throw new AccessControlException('Solo un super-admin puede modificar el rol super-admin.', 403);
        }

        Log::info('API: Actualizar rol', [
            'usuario' => $actor->email,
            'role_id' => $role->id,
            'params' => $data,
        ]);

        return DB::transaction(function () use ($role, $data) {
            if (isset($data['name'])) {
                $role->name = $data['name'];
                $role->save();
            }

            if (array_key_exists('permissions', $data)) {
                $role->syncPermissions($data['permissions']);
            }

            return $role->fresh('permissions');
        });
    }
}
