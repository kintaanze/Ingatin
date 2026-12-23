<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserReminderSetting extends Model
{
    protected $fillable = [
        'user_id',
        'timezone',
        'enabled',
        'first_reminder_minutes',
        'follow_up_minutes',
        'quiet_hours_start',
        'quiet_hours_end',
        'weekdays_only',
        'app_channel_enabled',
        'device_channel_enabled',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'weekdays_only' => 'boolean',
            'app_channel_enabled' => 'boolean',
            'device_channel_enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
