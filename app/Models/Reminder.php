<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $task_id
 * @property Carbon $scheduled_at
 * @property string $channel
 * @property string $status
 * @property bool $enabled
 * @property Carbon|null $sent_at
 * @property Carbon|null $processed_at
 */
class Reminder extends Model
{
    protected $fillable = [
        'user_id',
        'task_id',
        'scheduled_at',
        'channel',
        'status',
        'enabled',
        'sent_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'enabled' => 'boolean',
            'sent_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return HasMany<ReminderLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    /** @return HasMany<DeviceReminderDelivery, $this> */
    public function deviceDeliveries(): HasMany
    {
        return $this->hasMany(DeviceReminderDelivery::class);
    }
}
