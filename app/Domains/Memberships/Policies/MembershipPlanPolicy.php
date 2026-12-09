<?php

namespace App\Domains\Memberships\Policies;

use App\Domains\Memberships\Models\MembershipPlan;
use App\Models\User;

class MembershipPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('membership-plans.view');
    }

    /**
     * Global plans (branch_id null) are visible to any role with the
     * permission; branch plans only to users of that branch.
     */
    public function view(User $user, MembershipPlan $plan): bool
    {
        if (! $user->can('membership-plans.view')) {
            return false;
        }

        return $plan->branch_id === null
            || $user->canAccessBranch((int) $plan->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('membership-plans.create');
    }

    /**
     * Global plans are only editable by global-access roles (decision 4).
     */
    public function update(User $user, MembershipPlan $plan): bool
    {
        if (! $user->can('membership-plans.update')) {
            return false;
        }

        if ($plan->branch_id === null) {
            return $user->hasGlobalBranchAccess();
        }

        return $user->canAccessBranch((int) $plan->branch_id);
    }

    public function changeStatus(User $user, MembershipPlan $plan): bool
    {
        if (! $user->can('membership-plans.change-status')) {
            return false;
        }

        if ($plan->branch_id === null) {
            return $user->hasGlobalBranchAccess();
        }

        return $user->canAccessBranch((int) $plan->branch_id);
    }
}
