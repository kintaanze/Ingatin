<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $device_id
 * @property int $reminder_id
 * @property string $status
 * @property int $attempt_count
 * @property Carbon $available_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $played_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $next_attempt_at
 * @property string|null $last_error
 */
class DeviceReminderDelivery extends Model
{
    protected $fillable = [
        'device_id',
        'reminder_id',
        'status',
        'attempt_count',
        'available_at',
        'accepted_at',
        'played_at',
        'failed_at',
        'next_attempt_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'attempt_count' => 'integer',
            'available_at' => 'datetime',
            'accepted_at' => 'datetime',
            'played_at' => 'datetime',
            'failed_at' => 'datetime',
            'next_attempt_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return BelongsTo<Reminder, $this> */
    public function reminder(): BelongsTo
    {
        return $this->belongsTo(Reminder::class);
    }
}
