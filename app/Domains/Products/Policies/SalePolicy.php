<?php

namespace App\Domains\Products\Policies;

use App\Domains\Products\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('sales.view');
    }

    public function view(User $user, Sale $sale): bool
    {
        if (! $user->can('sales.view')) {
            return false;
        }

        return $user->canAccessBranch((int) $sale->branch_id);
    }

    /**
     * Selling is validated against the target branch inside the
     * service (never trust branch_id from the frontend).
     */
    public function create(User $user): bool
    {
        return $user->can('sales.create');
    }

    public function void(User $user, Sale $sale): bool
    {
        if (! $user->can('sales.void')) {
            return false;
        }

        return $user->canAccessBranch((int) $sale->branch_id);
    }
}
