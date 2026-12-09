<?php

namespace App\Domains\Memberships\Policies;

use App\Domains\Memberships\Models\Membership;
use App\Models\User;

class MembershipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('memberships.view');
    }

    public function view(User $user, Membership $membership): bool
    {
        return $user->can('memberships.view')
            && $user->canAccessBranch((int) $membership->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('memberships.create');
    }

    public function update(User $user, Membership $membership): bool
    {
        return $user->can('memberships.update')
            && $user->canAccessBranch((int) $membership->branch_id);
    }

    public function changeStatus(User $user, Membership $membership): bool
    {
        return $user->can('memberships.change-status')
            && $user->canAccessBranch((int) $membership->branch_id);
    }

    public function sessionsView(User $user, Membership $membership): bool
    {
        return $user->can('memberships.sessions.view')
            && $user->canAccessBranch((int) $membership->branch_id);
    }

    public function sessionsAdjust(User $user, Membership $membership): bool
    {
        return $user->can('memberships.sessions.adjust')
            && $user->canAccessBranch((int) $membership->branch_id);
    }
}
