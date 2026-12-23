<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCourseRequest;
use App\Http\Requests\UpdateCourseRequest;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Course::class);

        /** @var User $user */
        $user = $request->user();

        $courses = $user->courses()
            ->withCount([
                'tasks as tasks_count' => fn (Builder $query) => $query->where('user_id', $user->id),
                'tasks as completed_tasks_count' => fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->where('status', 'completed'),
            ])
            ->orderBy('name')
            ->get();

        $taskSummary = [
            'total' => $user->tasks()->count(),
            'completed' => $user->tasks()->where('status', 'completed')->count(),
        ];

        $nearestTasks = $user->tasks()
            ->with(['course' => fn (BelongsTo $query) => $query->where('user_id', $user->id)])
            ->where('status', 'pending')
            ->orderBy('due_date')
            ->orderBy('due_time')
            ->limit(3)
            ->get()
            ->map(fn ($task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'course_name' => $task->course?->name,
                'due_date' => $task->due_date->toDateString(),
            ]);

        return Inertia::render('Courses', [
            'courses' => $courses,
            'nearestTasks' => $nearestTasks,
            'taskSummary' => $taskSummary,
        ]);
    }

    public function store(StoreCourseRequest $request): RedirectResponse
    {
        Gate::authorize('create', Course::class);

        $request->user()->courses()->create($request->validated());

        return to_route('courses.index')->with('success', 'Mata kuliah berhasil ditambahkan.');
    }

    public function update(UpdateCourseRequest $request, string $course): RedirectResponse
    {
        $course = $request->user()->courses()->findOrFail($course);
        Gate::authorize('update', $course);

        $course->update($request->validated());

        return to_route('courses.index')->with('success', 'Mata kuliah berhasil diperbarui.');
    }

    public function destroy(Request $request, string $course): RedirectResponse
    {
        $course = $request->user()->courses()->findOrFail($course);
        Gate::authorize('delete', $course);

        $course->delete();

        return to_route('courses.index')->with('success', 'Mata kuliah dihapus. Tugas terkait tetap tersimpan.');
    }
}
