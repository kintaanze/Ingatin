<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserReminderSetting;

class UserReminderSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, UserReminderSetting $userReminderSetting): bool
    {
        return $userReminderSetting->user_id === $user->id;
    }

    public function update(User $user, UserReminderSetting $userReminderSetting): bool
    {
        return $userReminderSetting->user_id === $user->id;
    }
}
