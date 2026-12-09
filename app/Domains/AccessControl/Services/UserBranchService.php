<?php

namespace App\Domains\AccessControl\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserBranchService
{
    /**
     * @throws AccessControlException
     */
    public function listFor(int $userId): Collection
    {
        $target = $this->resolveUser($userId);

        return $target->branches()->orderBy('branches.name')->get();
    }

    /**
     * Assigns a branch to a user. The actor's branch access is always
     * validated through BranchAccessService (never trust branch_id).
     *
     * @param  array{branch_id: int, is_default?: bool}  $data
     *
     * @throws AccessControlException
     */
    public function assign(int $userId, array $data, User $actor): User
    {
        $target = $this->resolveUser($userId);
        $branchId = (int) $data['branch_id'];
        $isDefault = (bool) ($data['is_default'] ?? false);

        app(BranchAccessService::class)->assertCanAccessBranch($actor, $branchId);

        Log::info('API: Asignar sucursal a usuario', [
            'usuario' => $actor->email,
            'target' => $target->email,
            'branch_id' => $branchId,
            'is_default' => $isDefault,
        ]);

        return DB::transaction(function () use ($target, $branchId, $isDefault) {
            // Lock the user row to serialize default-branch updates for this
            // user, even when branch_user has no rows yet. Guarantees at most
            // one is_default=true under concurrent requests.
            User::whereKey($target->id)->lockForUpdate()->first();

            if ($isDefault) {
                DB::table('branch_user')
                    ->where('user_id', $target->id)
                    ->update(['is_default' => false]);
            }

            $target->branches()->syncWithoutDetaching([
                $branchId => ['is_default' => $isDefault],
            ]);

            return $target->fresh(['branches']);
        });
    }

    /**
     * @throws AccessControlException
     */
    public function remove(int $userId, int $branchId, User $actor): void
    {
        $target = $this->resolveUser($userId);

        app(BranchAccessService::class)->assertCanAccessBranch($actor, $branchId);

        Log::info('API: Retirar sucursal de usuario', [
            'usuario' => $actor->email,
            'target' => $target->email,
            'branch_id' => $branchId,
        ]);

        $detached = $target->branches()->detach($branchId);

        if ($detached === 0) {
            throw new AccessControlException(
                'El usuario no tiene esta sucursal asignada.',
                404,
            );
        }
    }

    /**
     * @throws AccessControlException
     */
    private function resolveUser(int $userId): User
    {
        $target = User::find($userId);

        if (! $target) {
            throw new AccessControlException('Usuario no encontrado.', 404);
        }

        return $target;
    }
}
