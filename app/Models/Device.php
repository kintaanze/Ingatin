<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $device_identifier
 * @property string|null $credential_hash
 * @property Carbon|null $activated_at
 * @property Carbon|null $activation_expires_at
 * @property Carbon|null $last_seen_at
 * @property string|null $last_ip_address
 * @property Carbon|null $revoked_at
 */
class Device extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'device_identifier',
        'type',
        'credential_hash',
        'activated_at',
        'activation_expires_at',
        'last_seen_at',
        'last_ip_address',
        'revoked_at',
        'metadata',
    ];

    protected $hidden = [
        'credential_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'activated_at' => 'datetime',
            'activation_expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ReminderLog, $this> */
    public function reminderLogs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    /** @return HasMany<DeviceReminderDelivery, $this> */
    public function reminderDeliveries(): HasMany
    {
        return $this->hasMany(DeviceReminderDelivery::class);
    }
}
