<?php

namespace App\Domains\Products\Policies;

use App\Domains\Products\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('products.view');
    }

    public function view(User $user, Product $product): bool
    {
        if (! $user->can('products.view')) {
            return false;
        }

        return $user->canAccessBranch((int) $product->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('products.create');
    }

    public function update(User $user, Product $product): bool
    {
        if (! $user->can('products.update')) {
            return false;
        }

        return $user->canAccessBranch((int) $product->branch_id);
    }

    public function changeStatus(User $user, Product $product): bool
    {
        if (! $user->can('products.change-status')) {
            return false;
        }

        return $user->canAccessBranch((int) $product->branch_id);
    }
}
