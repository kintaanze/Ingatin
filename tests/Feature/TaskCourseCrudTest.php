<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaskCourseCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_update_and_delete_their_courses(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post('/courses', [
            'name' => 'Algorithms',
            'code' => 'CS101',
            'lecturer' => 'Dr. Example',
            'semester' => 'Fall 2026',
        ])->assertRedirect('/courses');

        $course = $user->courses()->where('code', 'CS101')->firstOrFail();
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'user_id' => $user->id,
            'name' => 'Algorithms',
        ]);
        $this->get('/courses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Courses')
                ->has('courses', 1)
                ->where('courses.0.name', 'Algorithms')
                ->where('courses.0.tasks_count', 0));

        $this->put("/courses/{$course->id}", [
            'name' => 'Advanced Algorithms',
            'code' => 'CS101',
            'lecturer' => 'Dr. Example',
            'semester' => 'Fall 2026',
        ])->assertRedirect('/courses');

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'name' => 'Advanced Algorithms',
        ]);

        $this->delete("/courses/{$course->id}")->assertRedirect('/courses');

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
    }

    public function test_course_code_must_be_unique_per_user_and_required_fields_are_validated(): void
    {
        $user = User::factory()->create();
        $user->courses()->create(['name' => 'Existing Course', 'code' => 'CS101']);

        $this->actingAs($user)->from('/courses')->post('/courses', [
            'name' => '',
            'code' => 'CS101',
        ])->assertRedirect('/courses')
            ->assertSessionHasErrors(['name', 'code']);
    }

    public function test_course_routes_hide_records_owned_by_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $course = $otherUser->courses()->create(['name' => 'Private Course']);

        $this->actingAs($owner)->get('/courses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Courses')
                ->has('courses', 0));

        $this->put("/courses/{$course->id}", ['name' => 'Stolen Course'])
            ->assertNotFound();

        $this->delete("/courses/{$course->id}")->assertNotFound();

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'name' => 'Private Course',
            'user_id' => $otherUser->id,
        ]);
    }

    public function test_deleting_a_course_preserves_its_tasks_without_a_course(): void
    {
        $user = User::factory()->create();
        $course = $user->courses()->create(['name' => 'Algorithms']);
        $task = $user->tasks()->create([
            'course_id' => $course->id,
            'title' => 'Assignment',
            'due_date' => '2026-12-20',
        ]);

        $this->actingAs($user)->delete("/courses/{$course->id}")->assertRedirect('/courses');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'course_id' => null,
        ]);
    }

    public function test_user_can_create_update_change_status_and_delete_their_tasks(): void
    {
        $user = User::factory()->create();
        $course = $user->courses()->create(['name' => 'Algorithms']);
        $this->actingAs($user);

        $this->post('/tasks', [
            'title' => 'Sorting assignment',
            'description' => 'Implement a sorting algorithm.',
            'course_id' => $course->id,
            'due_date' => '2026-12-20',
            'due_time' => '15:30',
            'priority' => 'high',
        ])->assertRedirect('/tasks');

        $task = $user->tasks()->where('title', 'Sorting assignment')->firstOrFail();
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'user_id' => $user->id,
            'course_id' => $course->id,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        $this->put("/tasks/{$task->id}", [
            'title' => 'Updated sorting assignment',
            'description' => 'Updated details.',
            'course_id' => $course->id,
            'due_date' => '2026-12-21',
            'due_time' => '16:00',
            'priority' => 'medium',
        ])->assertRedirect('/tasks');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Updated sorting assignment',
            'priority' => 'medium',
        ]);
        $this->assertSame('2026-12-21', $task->fresh()->due_date->toDateString());

        $this->patch("/tasks/{$task->id}/status", ['status' => 'completed'])
            ->assertRedirect();
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'completed',
        ]);
        $this->assertNotNull($task->fresh()->completed_at);

        $this->patch("/tasks/{$task->id}/status", ['status' => 'pending'])
            ->assertRedirect();
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'pending',
            'completed_at' => null,
        ]);

        $this->delete("/tasks/{$task->id}")->assertRedirect();
        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_task_validation_rejects_invalid_deadline_priority_and_another_users_course(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherCourse = $otherUser->courses()->create(['name' => 'Private Course']);
        $payload = [
            'title' => 'Assignment',
            'course_id' => $otherCourse->id,
            'due_date' => 'not-a-date',
            'priority' => 'urgent',
        ];

        $this->actingAs($user)->from('/tasks')->post('/tasks', $payload)
            ->assertRedirect('/tasks')
            ->assertSessionHasErrors(['course_id', 'due_date', 'priority']);

        $this->assertDatabaseMissing('tasks', ['title' => 'Assignment']);
    }

    public function test_task_routes_hide_records_owned_by_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $task = $otherUser->tasks()->create([
            'title' => 'Private Assignment',
            'due_date' => '2026-12-20',
        ]);

        $this->actingAs($owner)->get('/tasks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->has('tasks', 0)
                ->where('counts.total', 0));

        $this->put("/tasks/{$task->id}", [
            'title' => 'Changed',
            'due_date' => '2026-12-20',
            'priority' => 'low',
        ])->assertNotFound();

        $this->patch("/tasks/{$task->id}/status", ['status' => 'completed'])
            ->assertNotFound();

        $this->delete("/tasks/{$task->id}")->assertNotFound();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Private Assignment',
            'user_id' => $otherUser->id,
        ]);
    }

    public function test_task_search_filters_and_sorting_use_the_authenticated_users_records(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $course = $user->courses()->create(['name' => 'Discrete Math']);
        $matchingTask = $user->tasks()->create([
            'course_id' => $course->id,
            'title' => 'Graph theory',
            'due_date' => '2026-12-20',
            'priority' => 'high',
        ]);
        $user->tasks()->create([
            'title' => 'Writing paper',
            'due_date' => '2026-12-12',
            'priority' => 'low',
        ]);
        $matchingTask->update(['status' => 'completed']);
        $otherUser->tasks()->create([
            'title' => 'Graph theory private',
            'due_date' => '2026-12-10',
            'priority' => 'high',
        ]);

        $this->actingAs($user)->get('/tasks?sort=desc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->has('tasks', 2)
                ->where('tasks.0.id', $matchingTask->id)
                ->where('tasks.1.title', 'Writing paper')
                ->where('filters.sort', 'desc')
                ->where('counts.total', 2));

        $this->get('/tasks?search=Graph&course_id='.$course->id.'&priority=high&status=completed')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->has('tasks', 1)
                ->where('tasks.0.id', $matchingTask->id)
                ->where('filters.status', 'completed')
                ->where('counts.total', 2)
                ->where('totalFiltered', 1));
    }

    public function test_dashboard_and_calendar_render_real_tasks_only_for_the_authenticated_user(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $course = $user->courses()->create(['name' => 'Discrete Math']);
        $task = $user->tasks()->create([
            'course_id' => $course->id,
            'title' => 'Graph theory project',
            'due_date' => '2026-12-12',
            'priority' => 'high',
        ]);
        $user->tasks()->create([
            'title' => 'Completed assignment',
            'due_date' => '2026-12-15',
            'status' => 'completed',
            'completed_at' => '2026-12-09 12:00:00',
        ]);
        $otherUser->tasks()->create([
            'title' => 'Another user task',
            'due_date' => '2026-12-11',
        ]);
        $user->devices()->create([
            'name' => 'My device',
            'device_identifier' => '11111111-1111-4111-8111-111111111111',
            'credential_hash' => hash('sha256', 'my-device-credential'),
            'last_seen_at' => '2026-12-10 08:00:00',
        ]);
        $otherUser->devices()->create([
            'name' => 'Another user device',
            'device_identifier' => '22222222-2222-4222-8222-222222222222',
            'credential_hash' => hash('sha256', 'another-device-credential'),
            'last_seen_at' => '2026-12-10 08:00:00',
        ]);

        $this->actingAs($user)->get('/dashboard?month=2026-12')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('summary.total', 2)
                ->where('summary.pending', 1)
                ->where('summary.completed', 1)
                ->where('summary.upcoming', 1)
                ->where('deviceSummary.registered', 1)
                ->where('deviceSummary.communicating', 1)
                ->has('upcomingTasks', 1)
                ->where('upcomingTasks.0.id', $task->id)
                ->where('upcomingTasks.0.title', 'Graph theory project')
                ->where('calendarTasks.0.due_date', '2026-12-12'));

        $this->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Calendar')
                ->where('month', '2026-12')
                ->has('tasks', 2)
                ->where('tasks.0.title', 'Graph theory project')
                ->where('tasks.0.course_name', 'Discrete Math')
                ->where('tasks.1.status', 'completed'));
    }

    public function test_private_task_routes_redirect_guests_to_login(): void
    {
        $this->get('/tasks')->assertRedirect('/login');
        $this->get('/courses')->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/calendar')->assertRedirect('/login');
    }
}
