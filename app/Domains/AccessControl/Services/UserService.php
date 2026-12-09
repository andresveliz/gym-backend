<?php

namespace App\Domains\AccessControl\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserService
{
    /**
     * Users visible to the actor: global roles see everyone; branch-scoped
     * roles see users sharing at least one of their branches plus users
     * without any branch assignment (pending-assignment workflow).
     */
    public function list(User $actor): Collection
    {
        $query = User::with(['roles', 'branches'])
            ->orderBy('name');

        if (! $actor->hasGlobalBranchAccess()) {
            $branchIds = $actor->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();

            $query->where(function (Builder $q) use ($branchIds) {
                $q->whereDoesntHave('branches')
                    ->orWhereHas('branches', fn (Builder $b) => $b->whereIn('branches.id', $branchIds));
            });
        }

        return $query->get();
    }

    /**
     * @param  array{name: string, email: string, password: string, roles?: array<int, string>}  $data
     *
     * @throws AccessControlException
     */
    public function create(array $data, User $actor): User
    {
        $roles = $data['roles'] ?? [];

        // Defense in depth: only a super-admin may grant the super-admin role.
        if (in_array('super-admin', $roles, true) && ! $actor->isSuperAdmin()) {
            throw new AccessControlException('Solo un super-admin puede asignar el rol super-admin.', 403);
        }

        Log::info('API: Crear usuario', [
            'usuario' => $actor->email,
            'email' => $data['email'],
            'roles' => $roles,
        ]);

        return DB::transaction(function () use ($data, $roles) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'status' => User::STATUS_ACTIVE,
            ]);

            if ($roles !== []) {
                $user->syncRoles($roles);
            }

            return $user->fresh(['roles', 'branches']);
        });
    }
}
