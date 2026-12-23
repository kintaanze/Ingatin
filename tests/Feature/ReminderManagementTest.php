<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReminderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_manage_multiple_reminders_for_a_task_and_keep_history_after_deletion(): void
    {
        $user = User::factory()->create();
        $task = $user->tasks()->create([
            'title' => 'Final project',
            'due_date' => '2026-12-20',
        ]);
        $this->actingAs($user);

        $this->post('/reminders', [
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10T10:00:00Z',
            'channel' => 'device',
        ])->assertRedirect('/reminders');

        $this->post('/reminders', [
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10T11:00:00Z',
            'channel' => 'app',
        ])->assertRedirect('/reminders');

        $reminder = $user->reminders()->where('channel', 'device')->firstOrFail();
        $this->assertDatabaseCount('reminders', 2);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'task_title' => 'Final project',
            'status' => 'scheduled',
        ]);

        $this->patch("/reminders/{$reminder->id}/enabled")->assertRedirect('/reminders');
        $this->assertFalse($reminder->fresh()->enabled);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'status' => 'paused',
        ]);

        $this->patch("/reminders/{$reminder->id}/enabled")->assertRedirect('/reminders');
        $this->assertTrue($reminder->fresh()->enabled);

        $this->put("/reminders/{$reminder->id}", [
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10T12:30:00Z',
            'channel' => 'app',
        ])->assertRedirect('/reminders');

        $this->assertSame('2026-12-10 12:30:00', $reminder->fresh()->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => $reminder->id,
            'status' => 'rescheduled',
        ]);

        $this->get('/reminders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reminders/Settings')
                ->has('reminders', 2)
                ->where('reminders.0.task_title', 'Final project'));

        $this->delete("/reminders/{$reminder->id}")->assertRedirect('/reminders');

        $this->assertDatabaseMissing('reminders', ['id' => $reminder->id]);
        $this->assertDatabaseHas('reminder_logs', [
            'reminder_id' => null,
            'task_id' => $task->id,
            'task_title' => 'Final project',
            'status' => 'cancelled',
        ]);
    }

    public function test_reminder_and_task_ownership_are_enforced(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownerTask = $owner->tasks()->create([
            'title' => 'My assignment',
            'due_date' => '2026-12-20',
        ]);
        $task = $otherUser->tasks()->create([
            'title' => 'Private assignment',
            'due_date' => '2026-12-20',
        ]);
        $reminder = $otherUser->reminders()->create([
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10 10:00:00',
            'channel' => 'app',
            'status' => 'pending',
            'enabled' => true,
        ]);

        $this->actingAs($owner)->post('/reminders', [
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10T10:00:00Z',
            'channel' => 'app',
        ])->assertSessionHasErrors('task_id');

        $this->put("/reminders/{$reminder->id}", [
            'task_id' => $ownerTask->id,
            'scheduled_at' => '2026-12-10T11:00:00Z',
            'channel' => 'app',
        ])->assertNotFound();

        $this->delete("/reminders/{$reminder->id}")->assertNotFound();

        $this->assertDatabaseHas('reminders', [
            'id' => $reminder->id,
            'user_id' => $otherUser->id,
        ]);
    }

    public function test_user_can_persist_reminder_settings_and_timezone(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/reminder-settings', [
            'enabled' => true,
            'first_reminder_minutes' => 60,
            'follow_up_minutes' => 180,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '06:00',
            'weekdays_only' => true,
            'app_channel_enabled' => true,
            'device_channel_enabled' => false,
            'timezone' => 'Asia/Jakarta',
        ])->assertRedirect('/reminders');

        $settings = $user->reminderSettings()->firstOrFail();
        $this->assertTrue($settings->enabled);
        $this->assertSame(60, $settings->first_reminder_minutes);
        $this->assertSame(180, $settings->follow_up_minutes);
        $this->assertSame('22:00', substr($settings->quiet_hours_start, 0, 5));
        $this->assertSame('06:00', substr($settings->quiet_hours_end, 0, 5));
        $this->assertTrue($settings->weekdays_only);
        $this->assertSame('Asia/Jakarta', $settings->timezone);
    }

    public function test_settings_reject_incomplete_quiet_hours_and_invalid_timezone(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/reminders')->put('/reminder-settings', [
            'enabled' => true,
            'first_reminder_minutes' => null,
            'follow_up_minutes' => null,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '',
            'weekdays_only' => false,
            'app_channel_enabled' => true,
            'device_channel_enabled' => false,
            'timezone' => 'Not/A_Timezone',
        ])->assertRedirect('/reminders')
            ->assertSessionHasErrors(['quiet_hours_end', 'timezone']);

        $this->assertDatabaseMissing('user_reminder_settings', ['user_id' => $user->id]);
    }

    public function test_completed_tasks_cannot_receive_new_reminders(): void
    {
        $user = User::factory()->create();
        $task = $user->tasks()->create([
            'title' => 'Completed assignment',
            'due_date' => '2026-12-20',
            'status' => 'completed',
        ]);

        $this->actingAs($user)->from('/reminders')->post('/reminders', [
            'task_id' => $task->id,
            'scheduled_at' => '2026-12-10T10:00:00Z',
            'channel' => 'app',
        ])->assertRedirect('/reminders')
            ->assertSessionHasErrors('task_id');

        $this->assertDatabaseCount('reminders', 0);
    }

    public function test_history_is_filtered_to_the_authenticated_users_records(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $task = $user->tasks()->create([
            'title' => 'Database project',
            'due_date' => '2026-12-20',
        ]);
        $otherTask = $otherUser->tasks()->create([
            'title' => 'Private database project',
            'due_date' => '2026-12-20',
        ]);
        $user->reminderLogs()->create([
            'task_id' => $task->id,
            'task_title' => $task->title,
            'channel' => 'app',
            'status' => 'processed',
            'attempted_at' => '2026-12-10 10:00:00',
        ]);
        $otherUser->reminderLogs()->create([
            'task_id' => $otherTask->id,
            'task_title' => $otherTask->title,
            'channel' => 'app',
            'status' => 'processed',
            'attempted_at' => '2026-12-10 10:00:00',
        ]);

        $this->actingAs($user)->get('/reminders/history?month=2026-12&status=processed&search=Database')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reminders/History')
                ->where('history.total', 1)
                ->where('history.data.0.task', 'Database project')
                ->where('counts.processed', 1));
    }

    public function test_reminder_routes_redirect_guests_to_login(): void
    {
        $this->get('/reminders')->assertRedirect('/login');
        $this->post('/reminders')->assertRedirect('/login');
        $this->get('/reminders/history')->assertRedirect('/login');
        $this->put('/reminder-settings')->assertRedirect('/login');
    }
}
