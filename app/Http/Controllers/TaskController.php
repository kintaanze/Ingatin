<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Requests\UpdateTaskStatusRequest;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('viewAny', Task::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'course_id' => [
                'nullable',
                'integer',
                Rule::exists('courses', 'id')->where(
                    fn ($query) => $query->where('user_id', $user->id),
                ),
            ],
            'status' => ['nullable', Rule::in(['pending', 'completed'])],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'sort' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $sort = $filters['sort'] ?? 'asc';
        $tasksQuery = $user->tasks()
            ->with(['course' => fn (BelongsTo $query) => $query->where('user_id', $user->id)])
            ->when($filters['search'] ?? null, function (Builder $query, string $search) use ($user): void {
                $query->where(function (Builder $query) use ($search, $user): void {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('course', function (Builder $query) use ($search, $user): void {
                            $query->where('user_id', $user->id)
                                ->where(function (Builder $query) use ($search): void {
                                    $query->where('name', 'like', "%{$search}%")
                                        ->orWhere('code', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->when(
                $filters['course_id'] ?? null,
                fn (Builder $query, int|string $courseId) => $query->where('course_id', $courseId),
            )
            ->when(
                $filters['status'] ?? null,
                fn (Builder $query, string $status) => $query->where('status', $status),
            )
            ->when(
                $filters['priority'] ?? null,
                fn (Builder $query, string $priority) => $query->where('priority', $priority),
            );

        $totalFiltered = (clone $tasksQuery)->count();
        $tasks = $tasksQuery
            ->orderBy('due_date', $sort)
            ->orderBy('due_time', $sort)
            ->get()
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'course_id' => $task->course_id,
                'course_name' => $task->course?->name,
                'due_date' => $task->due_date->toDateString(),
                'due_time' => $task->due_time?->format('H:i'),
                'priority' => $task->priority,
                'status' => $task->status,
            ]);

        return Inertia::render('Tasks/Index', [
            'tasks' => $tasks,
            'courses' => $user->courses()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'course_id' => isset($filters['course_id']) ? (int) $filters['course_id'] : '',
                'status' => $filters['status'] ?? '',
                'priority' => $filters['priority'] ?? '',
                'sort' => $sort,
            ],
            'counts' => [
                'total' => $user->tasks()->count(),
                'pending' => $user->tasks()->where('status', 'pending')->count(),
                'completed' => $user->tasks()->where('status', 'completed')->count(),
            ],
            'totalFiltered' => $totalFiltered,
        ]);
    }

    public function store(StoreTaskRequest $request): RedirectResponse
    {
        Gate::authorize('create', Task::class);

        $request->user()->tasks()->create($request->validated());

        return to_route('tasks.index')->with('success', 'Tugas berhasil ditambahkan.');
    }

    public function update(UpdateTaskRequest $request, string $task): RedirectResponse
    {
        $task = $request->user()->tasks()->findOrFail($task);
        Gate::authorize('update', $task);

        $task->update($request->validated());

        return to_route('tasks.index')->with('success', 'Tugas berhasil diperbarui.');
    }

    public function updateStatus(UpdateTaskStatusRequest $request, string $task): RedirectResponse
    {
        $task = $request->user()->tasks()->findOrFail($task);
        Gate::authorize('update', $task);

        $status = $request->validated('status');
        DB::transaction(function () use ($task, $status): void {
            $task->update([
                'status' => $status,
                'completed_at' => $status === 'completed' ? now('UTC') : null,
            ]);

            if ($status === 'completed') {
                $this->cancelPendingReminders($task, 'Pengingat dibatalkan karena tugas telah selesai.');
            }
        });

        return back()->with('success', 'Status tugas berhasil diperbarui.');
    }

    public function destroy(Request $request, string $task): RedirectResponse
    {
        $task = $request->user()->tasks()->findOrFail($task);
        Gate::authorize('delete', $task);

        DB::transaction(function () use ($task): void {
            $this->cancelPendingReminders($task, 'Pengingat dibatalkan karena tugas telah dihapus.');
            $task->delete();
        });

        return back()->with('success', 'Tugas berhasil dihapus.');
    }

    private function cancelPendingReminders(Task $task, string $message): void
    {
        $reminders = $task->reminders()
            ->where('status', 'pending')
            ->lockForUpdate()
            ->get();

        foreach ($reminders as $reminder) {
            $reminder->update([
                'status' => 'cancelled',
                'enabled' => false,
            ]);
            $reminder->logs()->create([
                'user_id' => $task->user_id,
                'task_id' => $task->id,
                'task_title' => $task->title,
                'channel' => $reminder->channel,
                'status' => 'cancelled',
                'attempted_at' => now('UTC'),
                'message' => $message,
            ]);
        }
    }
}
