<?php

namespace App\Console\Commands;

use App\Models\Reminder;
use App\Models\UserReminderSetting;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('app:process-due-reminders')]
#[Description('Process due reminders without sending them to an external device')]
class ProcessDueReminders extends Command
{
    public function handle(): int
    {
        $processedCount = 0;

        Reminder::query()
            ->where('status', 'pending')
            ->where('enabled', true)
            ->where('scheduled_at', '<=', now('UTC'))
            ->whereHas('user.reminderSettings', fn (Builder $query) => $query->where('enabled', true))
            ->orderBy('id')
            ->chunkById(100, function (Collection $reminders) use (&$processedCount): void {
                foreach ($reminders as $reminder) {
                    $processedCount += DB::transaction(function () use ($reminder): int {
                        $lockedReminder = Reminder::query()
                            ->whereKey($reminder->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            $lockedReminder === null
                            || $lockedReminder->status !== 'pending'
                            || ! $lockedReminder->enabled
                            || $lockedReminder->scheduled_at->isFuture()
                        ) {
                            return 0;
                        }

                        $lockedReminder->load(['task', 'user.reminderSettings']);
                        $settings = $lockedReminder->user->reminderSettings;

                        if (! $settings instanceof UserReminderSetting || ! $settings->enabled) {
                            return 0;
                        }

                        $processedAt = CarbonImmutable::now('UTC');
                        $task = $lockedReminder->task;

                        if ($task === null || $task->status === 'completed') {
                            $lockedReminder->update([
                                'status' => 'cancelled',
                                'enabled' => false,
                            ]);
                            $this->recordLog(
                                $lockedReminder,
                                'cancelled',
                                'Pengingat dibatalkan karena tugas telah selesai atau tidak tersedia.',
                                $processedAt,
                            );

                            return 0;
                        }

                        $deferredUntil = $this->nextAllowedTime($settings, $processedAt);

                        if ($deferredUntil !== null) {
                            $lockedReminder->update(['scheduled_at' => $deferredUntil]);
                            $this->recordLog(
                                $lockedReminder,
                                'rescheduled',
                                'Jadwal ditunda sesuai waktu tenang atau hari aktif pengguna.',
                                $processedAt,
                                [
                                    'rescheduled_until' => $deferredUntil->toIso8601String(),
                                ],
                            );

                            return 0;
                        }

                        $overdueSeconds = max(
                            0,
                            (int) $lockedReminder->scheduled_at->diffInSeconds($processedAt, false),
                        );
                        $metadata = $overdueSeconds > 0
                            ? ['late_by_seconds' => $overdueSeconds]
                            : null;

                        $lockedReminder->update(['status' => 'processing']);
                        $this->recordLog(
                            $lockedReminder,
                            'processing',
                            'Jadwal sedang diproses oleh backend; tidak ada pengiriman perangkat.',
                            $processedAt,
                            $metadata,
                        );

                        $lockedReminder->update([
                            'status' => 'processed',
                            'processed_at' => $processedAt,
                        ]);
                        $this->recordLog(
                            $lockedReminder,
                            'processed',
                            'Jadwal diproses backend. Pengiriman dan konfirmasi perangkat belum tersedia.',
                            $processedAt,
                            $metadata,
                        );

                        return 1;
                    });
                }
            });

        $this->info("Processed {$processedCount} due reminder(s).");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int|string>|null  $metadata
     */
    private function recordLog(
        Reminder $reminder,
        string $status,
        string $message,
        CarbonImmutable $attemptedAt,
        ?array $metadata = null,
    ): void {
        $reminder->logs()->create([
            'user_id' => $reminder->user_id,
            'task_id' => $reminder->task_id,
            'task_title' => $reminder->task?->title,
            'channel' => $reminder->channel,
            'status' => $status,
            'attempted_at' => $attemptedAt,
            'message' => $message,
            'metadata' => $metadata,
        ]);
    }

    private function nextAllowedTime(UserReminderSetting $settings, CarbonImmutable $now): ?CarbonImmutable
    {
        $candidate = $now->setTimezone($settings->timezone ?: 'UTC');
        $original = $candidate;

        for ($attempt = 0; $attempt < 8; $attempt++) {
            if ($settings->weekdays_only && $candidate->isWeekend()) {
                $time = $candidate->format('H:i:s');
                $candidate = $candidate->next(CarbonImmutable::MONDAY)->setTimeFromTimeString($time);

                continue;
            }

            $quietStart = $settings->quiet_hours_start;
            $quietEnd = $settings->quiet_hours_end;

            if ($quietStart === null || $quietEnd === null) {
                break;
            }

            $currentTime = $candidate->format('H:i:s');
            $quietStart = strlen($quietStart) === 5 ? $quietStart.':00' : $quietStart;
            $quietEnd = strlen($quietEnd) === 5 ? $quietEnd.':00' : $quietEnd;

            if ($quietStart < $quietEnd && $currentTime >= $quietStart && $currentTime < $quietEnd) {
                $candidate = $candidate->setTimeFromTimeString($quietEnd);

                continue;
            }

            if ($quietStart > $quietEnd && $currentTime >= $quietStart) {
                $candidate = $candidate->addDay()->setTimeFromTimeString($quietEnd);

                continue;
            }

            if ($quietStart > $quietEnd && $currentTime < $quietEnd) {
                $candidate = $candidate->setTimeFromTimeString($quietEnd);

                continue;
            }

            break;
        }

        return $candidate->equalTo($original) ? null : $candidate->utc();
    }
}
