<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReminderRequest;
use App\Http\Requests\UpdateReminderRequest;
use App\Models\Reminder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReminderController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('viewAny', Reminder::class);

        $settings = $user->reminderSettings;

        return Inertia::render('Reminders/Settings', [
            'settings' => [
                'enabled' => (bool) ($settings?->enabled ?? false),
                'first_reminder_minutes' => $settings?->first_reminder_minutes,
                'follow_up_minutes' => $settings?->follow_up_minutes,
                'quiet_hours_start' => $settings?->quiet_hours_start ? substr($settings->quiet_hours_start, 0, 5) : '',
                'quiet_hours_end' => $settings?->quiet_hours_end ? substr($settings->quiet_hours_end, 0, 5) : '',
                'weekdays_only' => (bool) ($settings?->weekdays_only ?? false),
                'app_channel_enabled' => (bool) ($settings?->app_channel_enabled ?? true),
                'device_channel_enabled' => (bool) ($settings?->device_channel_enabled ?? false),
                'timezone' => $settings?->timezone ?? 'UTC',
            ],
            'tasks' => $user->tasks()
                ->where('status', 'pending')
                ->orderBy('due_date')
                ->orderBy('due_time')
                ->get(['id', 'title', 'due_date']),
            'reminders' => $user->reminders()
                ->with('task:id,title')
                ->orderByDesc('scheduled_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Reminder $reminder): array => [
                    'id' => $reminder->id,
                    'task_id' => $reminder->task_id,
                    'task_title' => $reminder->task?->title ?? 'Tugas telah dihapus',
                    'scheduled_at' => $reminder->scheduled_at->toIso8601String(),
                    'channel' => $reminder->channel,
                    'status' => $reminder->status,
                    'enabled' => $reminder->enabled,
                    'processed_at' => $reminder->processed_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(StoreReminderRequest $request): RedirectResponse
    {
        Gate::authorize('create', Reminder::class);

        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $task = $user->tasks()->findOrFail($data['task_id']);
        $reminder = new Reminder([
            'user_id' => $user->id,
            'task_id' => $task->id,
        ]);

        Gate::authorize('createForTask', [$reminder, $task]);

        DB::transaction(function () use ($data, $task, $user): void {
            $reminder = $user->reminders()->create([
                'task_id' => $task->id,
                'scheduled_at' => CarbonImmutable::parse($data['scheduled_at'])->utc(),
                'channel' => $data['channel'],
                'status' => 'pending',
                'enabled' => true,
            ]);

            $this->recordLog($reminder, 'scheduled', 'Jadwal pengingat dibuat.');
        });

        return to_route('reminders.settings')->with('success', 'Jadwal pengingat berhasil dibuat.');
    }

    public function update(UpdateReminderRequest $request, string $reminder): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reminder = $user->reminders()->findOrFail($reminder);
        Gate::authorize('update', $reminder);

        if ($reminder->status !== 'pending') {
            return to_route('reminders.settings')->with('error', 'Jadwal yang sudah diproses tidak dapat diubah.');
        }

        $data = $request->validated();
        $task = $user->tasks()->findOrFail($data['task_id']);
        Gate::authorize('createForTask', [$reminder, $task]);

        $updated = DB::transaction(function () use ($data, $reminder, $task): bool {
            $lockedReminder = Reminder::query()
                ->whereKey($reminder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReminder->status !== 'pending') {
                return false;
            }

            $lockedReminder->update([
                'task_id' => $task->id,
                'scheduled_at' => CarbonImmutable::parse($data['scheduled_at'])->utc(),
                'channel' => $data['channel'],
            ]);
            $lockedReminder->load('task');

            $this->recordLog($lockedReminder, 'rescheduled', 'Jadwal pengingat diperbarui.');

            return true;
        });

        if (! $updated) {
            return to_route('reminders.settings')->with('error', 'Jadwal yang sudah diproses tidak dapat diubah.');
        }

        return to_route('reminders.settings')->with('success', 'Jadwal pengingat berhasil diperbarui.');
    }

    public function updateEnabled(Request $request, string $reminder): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reminder = $user->reminders()->findOrFail($reminder);
        Gate::authorize('update', $reminder);

        $enabled = DB::transaction(function () use ($reminder): ?bool {
            $lockedReminder = Reminder::query()
                ->whereKey($reminder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReminder->status !== 'pending') {
                return null;
            }

            $enabled = ! $lockedReminder->enabled;
            $lockedReminder->update(['enabled' => $enabled]);
            $this->recordLog(
                $lockedReminder,
                $enabled ? 'scheduled' : 'paused',
                $enabled ? 'Jadwal pengingat diaktifkan.' : 'Jadwal pengingat dinonaktifkan.',
            );

            return $enabled;
        });

        if ($enabled === null) {
            return to_route('reminders.settings')->with('error', 'Jadwal yang sudah diproses tidak dapat diaktifkan kembali.');
        }

        return to_route('reminders.settings')->with('success', $enabled ? 'Pengingat berhasil diaktifkan.' : 'Pengingat berhasil dinonaktifkan.');
    }

    public function destroy(Request $request, string $reminder): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reminder = $user->reminders()->findOrFail($reminder);
        Gate::authorize('delete', $reminder);

        DB::transaction(function () use ($reminder): void {
            $this->recordLog($reminder, 'cancelled', 'Jadwal pengingat dihapus oleh pengguna.');
            $reminder->delete();
        });

        return to_route('reminders.settings')->with('success', 'Jadwal pengingat berhasil dihapus.');
    }

    private function recordLog(Reminder $reminder, string $status, string $message): void
    {
        $reminder->logs()->create([
            'user_id' => $reminder->user_id,
            'task_id' => $reminder->task_id,
            'task_title' => $reminder->task?->title,
            'channel' => $reminder->channel,
            'status' => $status,
            'attempted_at' => now('UTC'),
            'message' => $message,
        ]);
    }
}
