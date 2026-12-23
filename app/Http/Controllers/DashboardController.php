<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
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
        $today = today();
        $upcomingEnd = $today->copy()->addDays(7);

        $calendarTasks = $user->tasks()
            ->with(['course' => fn (BelongsTo $query) => $query->where('user_id', $user->id)])
            ->whereBetween('due_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderBy('due_date')
            ->get()
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'due_date' => $task->due_date->toDateString(),
                'status' => $task->status,
            ]);

        $upcomingTasks = $user->tasks()
            ->with(['course' => fn (BelongsTo $query) => $query->where('user_id', $user->id)])
            ->where('status', 'pending')
            ->whereBetween('due_date', [$today->toDateString(), $upcomingEnd->toDateString()])
            ->orderBy('due_date')
            ->orderBy('due_time')
            ->limit(3)
            ->get()
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'course_name' => $task->course?->name,
                'due_date' => $task->due_date->toDateString(),
                'priority' => $task->priority,
            ]);

        $todayTasks = $user->tasks()
            ->with(['course' => fn (BelongsTo $query) => $query->where('user_id', $user->id)])
            ->where('status', 'pending')
            ->whereDate('due_date', $today->toDateString())
            ->orderBy('due_time')
            ->get()
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'course_name' => $task->course?->name,
            ]);

        return Inertia::render('Dashboard', [
            'month' => $month,
            'summary' => [
                'total' => $user->tasks()->count(),
                'pending' => $user->tasks()->where('status', 'pending')->count(),
                'completed' => $user->tasks()->where('status', 'completed')->count(),
                'upcoming' => $user->tasks()
                    ->where('status', 'pending')
                    ->whereBetween('due_date', [$today->toDateString(), $upcomingEnd->toDateString()])
                    ->count(),
            ],
            'upcomingTasks' => $upcomingTasks,
            'todayTasks' => $todayTasks,
            'calendarTasks' => $calendarTasks,
            'courses' => $user->courses()->orderBy('name')->get(['id', 'name']),
            'deviceSummary' => [
                'registered' => $user->devices()->count(),
                'communicating' => $user->devices()->whereNotNull('last_seen_at')->count(),
            ],
        ]);
    }
}
