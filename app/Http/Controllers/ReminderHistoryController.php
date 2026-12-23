<?php

namespace App\Http\Controllers;

use App\Models\ReminderLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReminderHistoryController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('viewAny', ReminderLog::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in([
                'scheduled',
                'rescheduled',
                'paused',
                'processing',
                'processed',
                'sent',
                'device_confirmed',
                'failed',
                'cancelled',
            ])],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = $filters['month'] ?? now('UTC')->format('Y-m');
        $monthStart = CarbonImmutable::parse($month.'-01', 'UTC')->startOfMonth();
        $monthEnd = $monthStart->addMonth();

        $historyQuery = $user->reminderLogs()
            ->where('attempted_at', '>=', $monthStart)
            ->where('attempted_at', '<', $monthEnd)
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('task_title', 'like', "%{$search}%")
                        ->orWhere('channel', 'like', "%{$search}%");
                });
            });

        $logs = $historyQuery
            ->with(['device:id,name', 'task:id,title'])
            ->orderByDesc('attempted_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (ReminderLog $log): array => [
                'id' => $log->id,
                'task' => $log->task_title ?? $log->task?->title ?? 'Tugas telah dihapus',
                'date' => $log->attempted_at->toIso8601String(),
                'channel' => $log->channel,
                'status' => $log->status,
                'device' => $log->device?->name,
                'message' => $log->message,
            ]);

        return Inertia::render('Reminders/History', [
            'history' => $logs,
            'counts' => [
                'total' => $user->reminderLogs()->count(),
                'processed' => $user->reminderLogs()->where('status', 'processed')->count(),
                'sent' => $user->reminderLogs()->where('status', 'sent')->count(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
                'month' => $month,
            ],
        ]);
    }
}
