<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Task $task): bool
    {
        return $task->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Task $task): bool
    {
        return $task->user_id === $user->id;
    }

    public function delete(User $user, Task $task): bool
    {
        return $task->user_id === $user->id;
    }

    public function createForCourse(User $user, Task $task, ?Course $course): bool
    {
        return $task->user_id === $user->id
            && ($course === null || $course->user_id === $user->id);
    }

    public function assignCourse(User $user, Task $task, ?Course $course): bool
    {
        return $task->user_id === $user->id
            && ($course === null || $course->user_id === $user->id);
    }
}
