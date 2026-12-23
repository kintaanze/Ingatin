<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $code
 * @property string|null $lecturer
 * @property string|null $semester
 * @property int $tasks_count
 * @property int $completed_tasks_count
 */
class Course extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'code',
        'lecturer',
        'semester',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
