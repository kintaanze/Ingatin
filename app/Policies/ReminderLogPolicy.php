<?php

namespace App\Policies;

use App\Models\ReminderLog;
use App\Models\User;

class ReminderLogPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ReminderLog $reminderLog): bool
    {
        return $reminderLog->user_id === $user->id;
    }
}
