<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = $filters['month'] ?? now()->format('Y-m');
        $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $tasks = $user->tasks()
            ->with(['course' => fn (BelongsTo $query) => $query->where('user_id', $user->id)])
            ->whereBetween('due_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderBy('due_date')
            ->orderBy('due_time')
            ->get()
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'course_name' => $task->course?->name,
                'due_date' => $task->due_date->toDateString(),
                'priority' => $task->priority,
                'status' => $task->status,
            ]);

        return Inertia::render('Calendar', [
            'month' => $month,
            'tasks' => $tasks,
            'courses' => $user->courses()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
