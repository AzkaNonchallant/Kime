<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Preferensi notifikasi pengguna (brief §6.10).
 *
 * Nilai default ada di migration; satu baris per pengguna dibuat saat pertama
 * kali dibutuhkan.
 */
#[Fillable([
    'user_id',
    'todo_reminders',
    'workout_reminders',
    'activity_reminders',
    'daily_summary',
    'import_pending',
    'push_enabled',
    'daily_summary_time',
])]
#[Hidden(['user_id'])]
class UserSetting extends Model
{
    protected $attributes = [
        'todo_reminders' => true,
        'workout_reminders' => true,
        'activity_reminders' => true,
        'daily_summary' => true,
        'import_pending' => true,
        'push_enabled' => false,
        'daily_summary_time' => '20:00:00',
    ];

    protected function casts(): array
    {
        return [
            'todo_reminders' => 'boolean',
            'workout_reminders' => 'boolean',
            'activity_reminders' => 'boolean',
            'daily_summary' => 'boolean',
            'import_pending' => 'boolean',
            'push_enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
