<?php

namespace App\Domains\Attendance\Policies;

use App\Domains\Attendance\Models\Attendance;
use App\Models\User;

class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('attendances.view');
    }

    public function view(User $user, Attendance $attendance): bool
    {
        return $user->can('attendances.view')
            && $user->canAccessBranch((int) $attendance->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('attendances.create');
    }

    public function createManual(User $user): bool
    {
        return $user->can('attendances.create-manual');
    }

    public function summary(User $user): bool
    {
        return $user->can('attendances.summary');
    }
}
