<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportPlaybackRequest;
use App\Models\Device;
use App\Models\DeviceReminderDelivery;
use App\Models\Reminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceReminderController extends Controller
{
    private const int MAX_DELIVERY_ATTEMPTS = 3;

    public function index(Request $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);
        $this->createAvailableDeliveries($device);
        $this->makeDueRetriesAvailable($device);

        $deliveries = $device->reminderDeliveries()
            ->with('reminder.task.course')
            ->where('status', 'available')
            ->whereHas('reminder', function (Builder $query) use ($device): void {
                $this->applyEligibleReminderConstraints($query, $device->user_id);
            })
            ->orderBy('available_at')
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->map(fn (DeviceReminderDelivery $delivery): array => $this->serializeDelivery($delivery));

        return response()->json([
            'data' => $deliveries,
            'timezone' => 'UTC',
            'task_timezone' => $device->user->reminderSettings?->timezone ?? 'UTC',
            'server_time_utc' => now('UTC')->toIso8601String(),
        ]);
    }

    public function accepted(Request $request, string $reminder): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        $result = DB::transaction(function () use ($device, $reminder): array {
            $delivery = $this->lockDelivery($device, $reminder);

            if (\in_array($delivery->status, ['accepted', 'played'], true)) {
                return ['delivery' => $delivery, 'conflict' => false];
            }

            if ($delivery->status !== 'available') {
                return ['delivery' => $delivery, 'conflict' => true];
            }

            if (! $this->isStillRelevant($delivery, $device)) {
                $this->cancelDelivery($delivery, $device);

                return ['delivery' => $delivery, 'conflict' => true];
            }

            $delivery->update([
                'status' => 'accepted',
                'accepted_at' => now('UTC'),
                'next_attempt_at' => now('UTC')->addMinutes(2),
            ]);
            $this->recordDeliveryLog($delivery, $device, 'accepted', 'Device reported receipt of the reminder.');

            return ['delivery' => $delivery->fresh('reminder.task.course'), 'conflict' => false];
        });

        if ($result['conflict']) {
            return response()->json(['message' => 'This reminder is no longer available for acceptance.'], 409);
        }

        return response()->json(['data' => $this->serializeDelivery($result['delivery'])]);
    }

    public function reportPlayback(ReportPlaybackRequest $request, string $reminder): JsonResponse
    {
        $device = $this->authenticatedDevice($request);
        $data = $request->validated();

        $result = DB::transaction(function () use ($data, $device, $reminder): array {
            $delivery = $this->lockDelivery($device, $reminder);

            if ($delivery->status === $data['status']) {
                return ['delivery' => $delivery, 'conflict' => false];
            }

            if ($delivery->status !== 'accepted') {
                return ['delivery' => $delivery, 'conflict' => true];
            }

            if (! $this->isStillRelevant($delivery, $device)) {
                $this->cancelDelivery($delivery, $device);

                return ['delivery' => $delivery, 'conflict' => true];
            }

            $now = now('UTC');

            if ($data['status'] === 'played') {
                $delivery->update([
                    'status' => 'played',
                    'played_at' => $now,
                    'next_attempt_at' => null,
                ]);
                $this->recordDeliveryLog($delivery, $device, 'played', 'Device reported that playback completed.');
            } else {
                $nextAttemptAt = match ($delivery->attempt_count) {
                    1 => $now->copy()->addMinute(),
                    2 => $now->copy()->addMinutes(5),
                    default => null,
                };
                $message = $data['message'];

                $delivery->update([
                    'status' => 'failed',
                    'failed_at' => $now,
                    'next_attempt_at' => $nextAttemptAt,
                    'last_error' => $message,
                ]);
                $this->recordDeliveryLog(
                    $delivery,
                    $device,
                    'playback_failed',
                    $message,
                    [
                        'error_code' => $data['error_code'],
                        'next_attempt_at' => $nextAttemptAt?->toIso8601String(),
                    ],
                );
            }

            return ['delivery' => $delivery->fresh('reminder.task.course'), 'conflict' => false];
        });

        if ($result['conflict']) {
            return response()->json(['message' => 'Playback can only be reported for an accepted, active reminder.'], 409);
        }

        return response()->json(['data' => $this->serializeDelivery($result['delivery'])]);
    }

    private function createAvailableDeliveries(Device $device): void
    {
        $reminderIds = $this->eligibleReminders($device->user_id)
            ->whereDoesntHave('deviceDeliveries', fn (Builder $query) => $query->where('device_id', $device->id))
            ->orderBy('processed_at')
            ->orderBy('id')
            ->limit(50)
            ->pluck('id');

        foreach ($reminderIds as $reminderId) {
            DB::transaction(function () use ($device, $reminderId): void {
                $reminder = $this->eligibleReminders($device->user_id)
                    ->whereKey($reminderId)
                    ->lockForUpdate()
                    ->first();

                if ($reminder === null) {
                    return;
                }

                $delivery = DeviceReminderDelivery::query()->firstOrCreate(
                    [
                        'device_id' => $device->id,
                        'reminder_id' => $reminder->id,
                    ],
                    [
                        'status' => 'available',
                        'attempt_count' => 1,
                        'available_at' => now('UTC'),
                    ],
                );

                if (! $delivery->wasRecentlyCreated) {
                    return;
                }

                $reminder->load('task');
                $this->recordDeliveryLog(
                    $delivery,
                    $device,
                    'available',
                    'Reminder is available for this device to retrieve.',
                );
            });
        }
    }

    private function makeDueRetriesAvailable(Device $device): void
    {
        $deliveryIds = DeviceReminderDelivery::query()
            ->where('device_id', $device->id)
            ->where(function (Builder $query): void {
                $query
                    ->where(function (Builder $query): void {
                        $query
                            ->where('status', 'accepted')
                            ->whereNotNull('next_attempt_at')
                            ->where('next_attempt_at', '<=', now('UTC'));
                    })
                    ->orWhere(function (Builder $query): void {
                        $query
                            ->where('status', 'failed')
                            ->where('attempt_count', '<', self::MAX_DELIVERY_ATTEMPTS)
                            ->whereNotNull('next_attempt_at')
                            ->where('next_attempt_at', '<=', now('UTC'));
                    });
            })
            ->orderBy('next_attempt_at')
            ->orderBy('id')
            ->limit(50)
            ->pluck('id');

        foreach ($deliveryIds as $deliveryId) {
            DB::transaction(function () use ($device, $deliveryId): void {
                $delivery = DeviceReminderDelivery::query()
                    ->where('device_id', $device->id)
                    ->with('reminder.task')
                    ->whereKey($deliveryId)
                    ->lockForUpdate()
                    ->first();

                if (
                    $delivery === null
                    || $delivery->next_attempt_at === null
                    || $delivery->next_attempt_at->isFuture()
                    || ! \in_array($delivery->status, ['accepted', 'failed'], true)
                    || $delivery->status === 'failed' && $delivery->attempt_count >= self::MAX_DELIVERY_ATTEMPTS
                ) {
                    return;
                }

                if (! $this->eligibleReminders($device->user_id)->whereKey($delivery->reminder_id)->exists()) {
                    $this->cancelDelivery($delivery, $device);

                    return;
                }

                if ($delivery->status === 'accepted' && $delivery->attempt_count >= self::MAX_DELIVERY_ATTEMPTS) {
                    $delivery->update([
                        'status' => 'expired',
                        'failed_at' => now('UTC'),
                        'next_attempt_at' => null,
                        'last_error' => 'Device did not report playback before the retry limit.',
                    ]);
                    $this->recordDeliveryLog(
                        $delivery,
                        $device,
                        'delivery_timeout',
                        'Device did not report playback before the retry limit.',
                    );

                    return;
                }

                $delivery->update([
                    'status' => 'available',
                    'attempt_count' => $delivery->attempt_count + 1,
                    'available_at' => now('UTC'),
                    'next_attempt_at' => null,
                    'failed_at' => null,
                    'last_error' => null,
                ]);
                $this->recordDeliveryLog(
                    $delivery,
                    $device,
                    'available',
                    'Reminder retry is available for this device.',
                );
            });
        }
    }

    /**
     * @return Builder<Reminder>
     */
    private function eligibleReminders(int $userId): Builder
    {
        $query = Reminder::query();
        $this->applyEligibleReminderConstraints($query, $userId);

        return $query;
    }

    private function applyEligibleReminderConstraints(Builder $query, int $userId): void
    {
        $query
            ->where('user_id', $userId)
            ->where('channel', 'device')
            ->where('status', 'processed')
            ->where('enabled', true)
            ->whereNull('sent_at')
            ->whereHas('task', fn (Builder $taskQuery) => $taskQuery->where('status', 'pending'))
            ->whereHas('user.reminderSettings', fn (Builder $settingsQuery) => $settingsQuery
                ->where('enabled', true)
                ->where('device_channel_enabled', true));
    }

    private function lockDelivery(Device $device, string $reminderId): DeviceReminderDelivery
    {
        return $device->reminderDeliveries()
            ->with('reminder.task.course', 'reminder.user.reminderSettings')
            ->whereHas('reminder', fn (Builder $query) => $query->where('user_id', $device->user_id))
            ->where('reminder_id', $reminderId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function isStillRelevant(DeviceReminderDelivery $delivery, Device $device): bool
    {
        $reminder = $delivery->reminder;

        return $reminder !== null
            && $reminder->user_id === $device->user_id
            && $reminder->channel === 'device'
            && $reminder->status === 'processed'
            && $reminder->enabled
            && $reminder->sent_at === null
            && $reminder->task?->status === 'pending'
            && $reminder->user?->reminderSettings?->enabled === true
            && $reminder->user?->reminderSettings?->device_channel_enabled === true;
    }

    private function cancelDelivery(DeviceReminderDelivery $delivery, Device $device): void
    {
        $delivery->update([
            'status' => 'cancelled',
            'next_attempt_at' => null,
        ]);
        $this->recordDeliveryLog(
            $delivery,
            $device,
            'delivery_cancelled',
            'Delivery cancelled because the reminder is no longer active.',
        );
    }

    /**
     * @param  array<string, int|string|null>  $metadata
     */
    private function recordDeliveryLog(
        DeviceReminderDelivery $delivery,
        Device $device,
        string $status,
        string $message,
        array $metadata = [],
    ): void {
        $reminder = $delivery->reminder;

        if ($reminder === null) {
            return;
        }

        $reminder->logs()->create([
            'user_id' => $device->user_id,
            'device_id' => $device->id,
            'task_id' => $reminder->task_id,
            'task_title' => $reminder->task?->title,
            'channel' => 'device',
            'status' => $status,
            'attempted_at' => now('UTC'),
            'message' => $message,
            'metadata' => [
                'delivery_id' => $delivery->id,
                'attempt' => $delivery->attempt_count,
                ...$metadata,
            ],
        ]);
    }

    /**
     * @return array<string, int|string|null|array<string, int|string|null>>
     */
    private function serializeDelivery(DeviceReminderDelivery $delivery): array
    {
        $reminder = $delivery->reminder;
        $task = $reminder?->task;

        return [
            'delivery_id' => $delivery->id,
            'reminder_id' => $reminder?->id,
            'status' => $delivery->status,
            'attempt' => $delivery->attempt_count,
            'available_at' => $delivery->available_at->utc()->toIso8601String(),
            'scheduled_at' => $reminder?->scheduled_at->utc()->toIso8601String(),
            'task' => $task === null ? null : [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'due_date' => $task->due_date->format('Y-m-d'),
                'due_time' => $task->due_time?->format('H:i:s'),
                'course' => $task->course?->name,
            ],
        ];
    }

    private function authenticatedDevice(Request $request): Device
    {
        $device = $request->attributes->get('authenticated_device');

        abort_unless($device instanceof Device, 401);

        return $device;
    }
}
