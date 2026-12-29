<?php

namespace App\Domains\AccessControl\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('users.view');
    }

    public function create(User $user): bool
    {
        return $user->can('users.create');
    }

    public function assignBranches(User $user, User $model): bool
    {
        return $user->can('users.assign-branches');
    }

    public function updateRoles(User $user, User $model): bool
    {
        return $user->can('users.create');
    }

    public function update(User $user, User $model): bool
    {
        return $user->can('users.create');
    }

    public function changeStatus(User $user, User $model): bool
    {
        return $user->can('users.create');
    }

    public function resetPassword(User $user, User $model): bool
    {
        return $user->can('users.create');
    }
}
