<?php

namespace App\Domains\Branches\Services;

use App\Domains\AccessControl\Services\UserBranchService;
use App\Domains\Branches\Exceptions\BranchException;
use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * User assignment scoped to a branch. Delegates the pivot work (and the
 * is_default invariant) to AccessControl's UserBranchService.
 */
class BranchUserService
{
    /**
     * @param  array{user_id: int, is_default?: bool}  $data
     *
     * @throws BranchException
     */
    public function assign(Branch $branch, array $data, User $actor): User
    {
        if ($branch->status !== 'active') {
            throw new BranchException(
                'No se pueden asignar usuarios a una sucursal inactiva.',
                409,
            );
        }

        return app(UserBranchService::class)->assign(
            (int) $data['user_id'],
            [
                'branch_id' => $branch->id,
                'is_default' => (bool) ($data['is_default'] ?? false),
            ],
            $actor,
        );
    }

    public function remove(Branch $branch, int $userId, User $actor): void
    {
        Log::info('API: Retirar usuario de sucursal', [
            'usuario' => $actor->email,
            'branch_id' => $branch->id,
            'user_id' => $userId,
        ]);

        app(UserBranchService::class)->remove($userId, $branch->id, $actor);
    }
}
