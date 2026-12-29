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
     * Password assigned by an admin reset; the user must change it on
     * next login (must_change_password flag).
     */
    public const RESET_PASSWORD_DEFAULT = '12345678';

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

    /**
     * Replaces the target user's roles with the given list (full sync).
     *
     * @param  array<int, string>  $roles
     *
     * @throws AccessControlException
     */
    public function updateRoles(User $target, array $roles, User $actor): User
    {
        if (! $actor->isSuperAdmin()) {
            if (in_array('super-admin', $roles, true)) {
                throw new AccessControlException('Solo un super-admin puede asignar el rol super-admin.', 403);
            }

            if ($target->hasRole('super-admin')) {
                throw new AccessControlException('Solo un super-admin puede modificar los roles de un super-admin.', 403);
            }
        }

        Log::info('API: Cambiar roles de usuario', [
            'usuario' => $actor->email,
            'target_user_id' => $target->id,
            'roles' => $roles,
        ]);

        return DB::transaction(function () use ($target, $roles) {
            $target->syncRoles($roles);

            return $target->fresh(['roles']);
        });
    }

    /**
     * @param  array{name?: string, email?: string}  $data
     *
     * @throws AccessControlException
     */
    public function update(User $target, array $data, User $actor): User
    {
        $this->guardSuperAdminTarget($target, $actor, 'modificar');

        Log::info('API: Actualizar usuario', [
            'usuario' => $actor->email,
            'target_user_id' => $target->id,
            'params' => $data,
        ]);

        return DB::transaction(function () use ($target, $data) {
            $target->fill($data);
            $target->save();

            return $target->fresh(['roles', 'branches']);
        });
    }

    /**
     * @throws AccessControlException
     */
    public function updateStatus(User $target, string $status, User $actor): User
    {
        $this->guardSuperAdminTarget($target, $actor, 'modificar');

        Log::info('API: Cambiar estado de usuario', [
            'usuario' => $actor->email,
            'target_user_id' => $target->id,
            'status' => $status,
        ]);

        return DB::transaction(function () use ($target, $status) {
            $target->status = $status;
            $target->save();

            return $target->fresh(['roles', 'branches']);
        });
    }

    /**
     * Resets the password to the default value, forces a change on next
     * login and revokes every existing token of the target user.
     *
     * @throws AccessControlException
     */
    public function resetPassword(User $target, User $actor): User
    {
        $this->guardSuperAdminTarget($target, $actor, 'resetear el password de');

        Log::info('API: Resetear password de usuario', [
            'usuario' => $actor->email,
            'target_user_id' => $target->id,
        ]);

        return DB::transaction(function () use ($target) {
            $target->password = self::RESET_PASSWORD_DEFAULT;
            $target->must_change_password = true;
            $target->save();

            $target->tokens()->delete();

            return $target->fresh(['roles', 'branches']);
        });
    }

    /**
     * Defense in depth: only a super-admin may modify a super-admin user.
     *
     * @throws AccessControlException
     */
    private function guardSuperAdminTarget(User $target, User $actor, string $action): void
    {
        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            throw new AccessControlException(
                "Solo un super-admin puede {$action} a un super-admin.",
                403,
            );
        }
    }
}
