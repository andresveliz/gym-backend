<?php

namespace App\Domains\AccessControl\Policies;

use App\Domains\Branches\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('branches.view');
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->can('branches.view')
            && $user->canAccessBranch($branch->id);
    }

    public function create(User $user): bool
    {
        return $user->can('branches.create');
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->can('branches.update')
            && $user->canAccessBranch($branch->id);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->can('branches.delete')
            && $user->canAccessBranch($branch->id);
    }

    /**
     * List the users assigned to a branch (requires users.view).
     */
    public function viewUsers(User $user, Branch $branch): bool
    {
        return $user->can('users.view')
            && $user->canAccessBranch($branch->id);
    }

    /**
     * Assign/remove users on a branch (requires users.assign-branches).
     */
    public function manageUsers(User $user, Branch $branch): bool
    {
        return $user->can('users.assign-branches')
            && $user->canAccessBranch($branch->id);
    }
}
