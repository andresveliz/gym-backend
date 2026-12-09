<?php

namespace App\Domains\Memberships\Policies;

use App\Domains\Memberships\Models\Promotion;
use App\Models\User;

/**
 * Promotions are global assets: no branch restriction applies (decision
 * 4 keeps promotion create/update/change-status for global roles only,
 * which is enforced by the permission matrix in the seeders).
 */
class PromotionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('promotions.view');
    }

    public function view(User $user, Promotion $promotion): bool
    {
        return $user->can('promotions.view');
    }

    public function create(User $user): bool
    {
        return $user->can('promotions.create');
    }

    public function update(User $user, Promotion $promotion): bool
    {
        return $user->can('promotions.update');
    }

    public function changeStatus(User $user, Promotion $promotion): bool
    {
        return $user->can('promotions.change-status');
    }
}
