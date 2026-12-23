<?php

namespace App\Policies;

use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;

class ReminderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Reminder $reminder): bool
    {
        return $reminder->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Reminder $reminder): bool
    {
        return $reminder->user_id === $user->id;
    }

    public function delete(User $user, Reminder $reminder): bool
    {
        return $reminder->user_id === $user->id;
    }

    public function createForTask(User $user, Reminder $reminder, Task $task): bool
    {
        return $reminder->user_id === $user->id
            && $task->user_id === $user->id;
    }
}
