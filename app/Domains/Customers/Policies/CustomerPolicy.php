<?php

namespace App\Domains\Customers\Policies;

use App\Domains\Customers\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('customers.view');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->can('customers.view')
            && $user->canAccessBranch($customer->registro_branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('customers.create');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->can('customers.update')
            && $user->canAccessBranch($customer->registro_branch_id);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->can('customers.delete')
            && $user->canAccessBranch($customer->registro_branch_id);
    }

    public function changeStatus(User $user, Customer $customer): bool
    {
        return $user->can('customers.change-status')
            && $user->canAccessBranch($customer->registro_branch_id);
    }

    public function uploadPhoto(User $user, Customer $customer): bool
    {
        return $user->can('customers.upload-photo')
            && $user->canAccessBranch($customer->registro_branch_id);
    }

    public function deletePhoto(User $user, Customer $customer): bool
    {
        return $user->can('customers.delete-photo')
            && $user->canAccessBranch($customer->registro_branch_id);
    }

    /**
     * Code lookup for future attendance check-ins. Uses a dedicated
     * permission and does not expose personal data; branch restriction
     * does not apply so a customer can be looked up at any branch.
     */
    public function lookupCode(User $user): bool
    {
        return $user->can('customers.lookup');
    }
}
