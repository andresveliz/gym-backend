<?php

namespace App\Domains\Payments\Policies;

use App\Domains\Payments\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payments.view');
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->can('payments.view')
            && $user->canAccessBranch((int) $payment->branch_id);
    }

    /**
     * Payments are only created as part of a membership contract;
     * this ability guards that contract step.
     */
    public function create(User $user): bool
    {
        return $user->can('payments.create');
    }
}
