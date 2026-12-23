<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_owned_records_have_working_relations_and_are_isolated(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $course = $owner->courses()->create(['name' => 'Course Alpha']);
        $otherCourse = $otherUser->courses()->create(['name' => 'Course Beta']);
        $task = $course->tasks()->create([
            'user_id' => $owner->id,
            'title' => 'Task Alpha',
            'due_date' => '2026-12-09',
        ]);
        $reminder = $task->reminders()->create([
            'user_id' => $owner->id,
            'scheduled_at' => '2026-12-08 12:00:00',
        ]);
        $device = $owner->devices()->create([
            'name' => 'Personal Device',
            'device_identifier' => '11111111-1111-4111-8111-111111111111',
            'credential_hash' => hash('sha256', 'device-secret'),
        ]);
        $log = $owner->reminderLogs()->create([
            'reminder_id' => $reminder->id,
            'task_id' => $task->id,
            'device_id' => $device->id,
            'task_title' => $task->title,
            'channel' => 'device',
            'status' => 'sent',
            'attempted_at' => '2026-12-08 12:00:00',
        ]);
        $settings = $owner->reminderSettings()->create();

        $this->assertSame(1, $owner->courses()->count());
        $this->assertSame(1, $owner->tasks()->count());
        $this->assertSame(0, $owner->tasks()->whereBelongsTo($otherCourse, 'course')->count());
        $this->assertSame($owner->id, $task->user->id);
        $this->assertSame($course->id, $task->course->id);
        $this->assertSame($task->id, $reminder->task->id);
        $this->assertSame($device->id, $log->device->id);
        $this->assertSame($owner->id, $settings->user->id);
        $this->assertArrayNotHasKey('credential_hash', $device->toArray());
    }

    public function test_deleting_course_detaches_tasks_and_task_deletion_preserves_logs(): void
    {
        $owner = User::factory()->create();
        $course = $owner->courses()->create(['name' => 'Course Alpha']);
        $task = $owner->tasks()->create([
            'course_id' => $course->id,
            'title' => 'Task Alpha',
            'due_date' => '2026-12-09',
        ]);
        $reminder = $task->reminders()->create([
            'user_id' => $owner->id,
            'scheduled_at' => '2026-12-08 12:00:00',
        ]);
        $log = $owner->reminderLogs()->create([
            'reminder_id' => $reminder->id,
            'task_id' => $task->id,
            'task_title' => $task->title,
            'channel' => 'app',
            'status' => 'sent',
            'attempted_at' => '2026-12-08 12:00:00',
        ]);

        $course->delete();

        $this->assertModelExists($task->refresh());
        $this->assertNull($task->course_id);

        $task->delete();

        $this->assertModelMissing($reminder);
        $this->assertModelExists($log->refresh());
        $this->assertNull($log->reminder_id);
        $this->assertNull($log->task_id);
        $this->assertSame('Task Alpha', $log->task_title);
    }

    public function test_foreign_keys_reject_domain_records_without_a_valid_owner(): void
    {
        $this->expectException(QueryException::class);

        Course::query()->create([
            'user_id' => 999999,
            'name' => 'Orphan course',
        ]);
    }

    public function test_deleting_a_user_removes_their_owned_domain_records(): void
    {
        $owner = User::factory()->create();
        $course = $owner->courses()->create(['name' => 'Course Alpha']);
        $task = $owner->tasks()->create([
            'course_id' => $course->id,
            'title' => 'Task Alpha',
            'due_date' => '2026-12-09',
        ]);
        $reminder = $task->reminders()->create([
            'user_id' => $owner->id,
            'scheduled_at' => '2026-12-08 12:00:00',
        ]);
        $device = $owner->devices()->create([
            'name' => 'Personal Device',
            'device_identifier' => '22222222-2222-4222-8222-222222222222',
            'credential_hash' => hash('sha256', 'device-secret'),
        ]);
        $owner->reminderSettings()->create();

        $owner->delete();

        $this->assertModelMissing($course);
        $this->assertModelMissing($task);
        $this->assertModelMissing($reminder);
        $this->assertModelMissing($device);
    }
}
