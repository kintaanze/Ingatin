<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskReminderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_completing_a_task_cancels_pending_reminders_and_records_the_reason(): void
    {
        $user = User::factory()->create();
        $task = $user->tasks()->create([
            'title' => 'Finished assignment',
            'due_date' => '2026-12-20',
        ]);
        $reminder = $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-18 10:00:00',
            'channel' => 'app',
            'status' => 'pending',
            'enabled' => true,
        ]);

        $this->actingAs($user)->patch("/tasks/{$task->id}/status", [
            'status' => 'completed',
        ])->assertRedirect();

        $this->assertSame('cancelled', $reminder->fresh()->status);
        $this->assertFalse($reminder->fresh()->enabled);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'task_id' => $task->id,
            'task_title' => 'Finished assignment',
            'status' => 'cancelled',
        ]);
    }

    public function test_deleting_a_task_cancels_schedules_and_preserves_a_history_snapshot(): void
    {
        $user = User::factory()->create();
        $task = $user->tasks()->create([
            'title' => 'Deleted assignment',
            'due_date' => '2026-12-20',
        ]);
        $reminder = $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-18 10:00:00',
            'channel' => 'device',
            'status' => 'pending',
            'enabled' => true,
        ]);

        $this->actingAs($user)->delete("/tasks/{$task->id}")->assertRedirect();

        $this->assertDatabaseMissing('reminders', ['id' => $reminder->id]);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => null,
            'task_id' => null,
            'task_title' => 'Deleted assignment',
            'status' => 'cancelled',
        ]);
    }
}
