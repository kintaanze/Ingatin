<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessDueRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_reminders_are_processed_once_and_not_marked_as_sent(): void
    {
        $this->travelTo('2026-12-10 12:00:00 UTC');
        $user = User::factory()->create();
        $user->reminderSettings()->create([
            'enabled' => true,
            'timezone' => 'UTC',
        ]);
        $task = $user->tasks()->create([
            'title' => 'Final project',
            'due_date' => '2026-12-20',
        ]);
        $reminder = $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10 10:00:00',
            'channel' => 'device',
            'status' => 'pending',
            'enabled' => true,
        ]);
        $reminder->logs()->create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'task_title' => $task->title,
            'channel' => 'device',
            'status' => 'scheduled',
            'attempted_at' => '2026-12-10 09:00:00',
        ]);

        $this->artisan('app:process-due-reminders')->assertSuccessful();

        $this->assertSame('processed', $reminder->fresh()->status);
        $this->assertSame('2026-12-10 12:00:00', $reminder->fresh()->processed_at->format('Y-m-d H:i:s'));
        $this->assertNull($reminder->fresh()->sent_at);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'status' => 'processing',
        ]);
        $processedLog = $reminder->logs()->where('status', 'processed')->firstOrFail();
        $this->assertSame(7200, $processedLog->metadata['late_by_seconds']);

        $this->artisan('app:process-due-reminders')->assertSuccessful();

        $this->assertDatabaseCount('reminder_logs', 3);
    }

    public function test_completed_tasks_cancel_due_reminders_without_claiming_delivery(): void
    {
        $this->travelTo('2026-12-10 12:00:00 UTC');
        $user = User::factory()->create();
        $user->reminderSettings()->create(['enabled' => true, 'timezone' => 'UTC']);
        $task = $user->tasks()->create([
            'title' => 'Completed work',
            'due_date' => '2026-12-10',
            'status' => 'completed',
        ]);
        $reminder = $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10 11:00:00',
            'channel' => 'app',
            'status' => 'pending',
            'enabled' => true,
        ]);

        $this->artisan('app:process-due-reminders')->assertSuccessful();

        $this->assertSame('cancelled', $reminder->fresh()->status);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseMissing('reminder_logs', [
            'reminder_id' => $reminder->id,
            'status' => 'sent',
        ]);
    }

    public function test_quiet_hours_defer_due_reminders_using_the_users_timezone(): void
    {
        $this->travelTo('2026-12-10 15:00:00 UTC');
        $user = User::factory()->create();
        $user->reminderSettings()->create([
            'enabled' => true,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '06:00',
            'timezone' => 'Asia/Jakarta',
        ]);
        $task = $user->tasks()->create([
            'title' => 'Study session',
            'due_date' => '2026-12-20',
        ]);
        $reminder = $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10 14:30:00',
            'channel' => 'app',
            'status' => 'pending',
            'enabled' => true,
        ]);

        $this->artisan('app:process-due-reminders')->assertSuccessful();

        $this->assertSame('pending', $reminder->fresh()->status);
        $this->assertSame('2026-12-10 23:00:00', $reminder->fresh()->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'status' => 'rescheduled',
        ]);
    }

    public function test_weekend_reminders_are_deferred_to_the_next_weekday(): void
    {
        $this->travelTo('2026-12-12 10:00:00 UTC');
        $user = User::factory()->create();
        $user->reminderSettings()->create([
            'enabled' => true,
            'weekdays_only' => true,
            'timezone' => 'UTC',
        ]);
        $task = $user->tasks()->create([
            'title' => 'Weekend study',
            'due_date' => '2026-12-20',
        ]);
        $reminder = $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-12 09:00:00',
            'channel' => 'app',
            'status' => 'pending',
            'enabled' => true,
        ]);

        $this->artisan('app:process-due-reminders')->assertSuccessful();

        $this->assertSame('2026-12-14 10:00:00', $reminder->fresh()->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertSame('pending', $reminder->fresh()->status);
    }

    public function test_reminders_are_not_processed_when_the_user_has_disabled_them(): void
    {
        $this->travelTo('2026-12-10 12:00:00 UTC');
        $user = User::factory()->create();
        $user->reminderSettings()->create(['enabled' => false, 'timezone' => 'UTC']);
        $task = $user->tasks()->create([
            'title' => 'Paused task',
            'due_date' => '2026-12-20',
        ]);
        $reminder = $user->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10 11:00:00',
            'channel' => 'app',
            'status' => 'pending',
            'enabled' => true,
        ]);

        $this->artisan('app:process-due-reminders')->assertSuccessful();

        $this->assertSame('pending', $reminder->fresh()->status);
        $this->assertDatabaseCount('reminder_logs', 0);
    }
}
