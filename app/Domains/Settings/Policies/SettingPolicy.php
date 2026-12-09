<?php

namespace App\Domains\Settings\Policies;

use App\Models\User;

class SettingPolicy
{
    public function update(User $user): bool
    {
        return $user->can('settings.update');
    }
}
