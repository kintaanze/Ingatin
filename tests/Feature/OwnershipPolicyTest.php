<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnershipPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_cannot_view_update_or_delete_another_users_records(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $course = $owner->courses()->create(['name' => 'Course Alpha']);
        $otherCourse = $otherUser->courses()->create(['name' => 'Course Beta']);
        $task = $owner->tasks()->create([
            'course_id' => $course->id,
            'title' => 'Task Alpha',
            'due_date' => '2026-12-11',
        ]);
        $otherTask = $otherUser->tasks()->create([
            'course_id' => $otherCourse->id,
            'title' => 'Task Beta',
            'due_date' => '2026-12-12',
        ]);
        $reminder = $task->reminders()->create([
            'user_id' => $owner->id,
            'scheduled_at' => '2026-12-10 12:00:00',
        ]);
        $otherReminder = $otherTask->reminders()->create([
            'user_id' => $otherUser->id,
            'scheduled_at' => '2026-12-10 13:00:00',
        ]);
        $device = $owner->devices()->create([
            'name' => 'Owner device',
            'device_identifier' => '33333333-3333-4333-8333-333333333333',
            'credential_hash' => hash('sha256', 'owner-secret'),
        ]);
        $otherDevice = $otherUser->devices()->create([
            'name' => 'Other device',
            'device_identifier' => '44444444-4444-4444-8444-444444444444',
            'credential_hash' => hash('sha256', 'other-secret'),
        ]);
        $log = $owner->reminderLogs()->create([
            'reminder_id' => $reminder->id,
            'task_id' => $task->id,
            'device_id' => $device->id,
            'channel' => 'app',
            'status' => 'sent',
            'attempted_at' => '2026-12-10 12:00:00',
        ]);
        $otherLog = $otherUser->reminderLogs()->create([
            'reminder_id' => $otherReminder->id,
            'task_id' => $otherTask->id,
            'device_id' => $otherDevice->id,
            'channel' => 'app',
            'status' => 'sent',
            'attempted_at' => '2026-12-10 13:00:00',
        ]);
        $settings = $owner->reminderSettings()->create();
        $otherSettings = $otherUser->reminderSettings()->create();

        foreach ([
            [$course, 'view'],
            [$course, 'update'],
            [$course, 'delete'],
            [$task, 'view'],
            [$task, 'update'],
            [$task, 'delete'],
            [$reminder, 'view'],
            [$reminder, 'update'],
            [$reminder, 'delete'],
            [$device, 'view'],
            [$device, 'update'],
            [$device, 'delete'],
            [$log, 'view'],
            [$settings, 'view'],
            [$settings, 'update'],
        ] as [$model, $ability]) {
            $this->assertTrue($owner->can($ability, $model));
        }

        foreach ([
            [$otherCourse, 'view'],
            [$otherCourse, 'update'],
            [$otherCourse, 'delete'],
            [$otherTask, 'view'],
            [$otherTask, 'update'],
            [$otherTask, 'delete'],
            [$otherReminder, 'view'],
            [$otherReminder, 'update'],
            [$otherReminder, 'delete'],
            [$otherDevice, 'view'],
            [$otherDevice, 'update'],
            [$otherDevice, 'delete'],
            [$otherLog, 'view'],
            [$otherSettings, 'view'],
            [$otherSettings, 'update'],
        ] as [$model, $ability]) {
            $this->assertFalse($owner->can($ability, $model));
        }
    }

    public function test_task_and_reminder_policies_require_same_user_owned_parent_records(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $course = $owner->courses()->create(['name' => 'Course Alpha']);
        $otherCourse = $otherUser->courses()->create(['name' => 'Course Beta']);
        $task = $owner->tasks()->make([
            'course_id' => $course->id,
            'title' => 'Task Alpha',
            'due_date' => '2026-12-11',
        ]);
        $otherTask = $otherUser->tasks()->create([
            'course_id' => $otherCourse->id,
            'title' => 'Task Beta',
            'due_date' => '2026-12-12',
        ]);
        $reminder = new Reminder(['user_id' => $owner->id]);
        $otherReminder = new Reminder(['user_id' => $otherUser->id]);

        $this->assertTrue($owner->can('createForCourse', [$task, $course]));
        $this->assertFalse($owner->can('createForCourse', [$task, $otherCourse]));
        $this->assertFalse($owner->can('assignCourse', [$task, $otherCourse]));
        $this->assertTrue($owner->can('assignCourse', [$task, null]));
        $this->assertTrue($owner->can('createForTask', [$reminder, $task]));
        $this->assertFalse($owner->can('createForTask', [$reminder, $otherTask]));
        $this->assertFalse($owner->can('createForTask', [$otherReminder, $task]));
    }
}
