<?php

namespace App\Domains\AccessControl\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Centralized branch-access checks. Single source of truth for
 * verifying whether a user may operate on a given branch.
 * Never trust branch_id from the frontend without going through here.
 *
 * Access rules:
 * - super-admin and admin-general: global access (all branches,
 *   including branches created later — no hooks needed).
 * - Any other user: only branches assigned in branch_user.
 */
class BranchAccessService
{
    public function canAccessBranch(User $user, int $branchId): bool
    {
        return $user->canAccessBranch($branchId);
    }

    /**
     * @throws AccessControlException
     */
    public function assertCanAccessBranch(User $user, int $branchId): void
    {
        if (! $this->canAccessBranch($user, $branchId)) {
            Log::info('API: Denegado acceso a sucursal', [
                'usuario' => $user->email,
                'branch_id' => $branchId,
            ]);

            throw new AccessControlException('No tienes acceso a esta sucursal.', 403);
        }
    }
}
