<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'user_id',
    'task_category_id',
    'parent_task_id',
    'title',
    'description',
    'priority',
    'status',
    'starts_at',
    'due_at',
    'reminder_at',
    'completed_at',
    'sort_order',
])]
class Task extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'priority' => 'normal',
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'starts_at' => 'datetime',
            'due_at' => 'datetime',
            'reminder_at' => 'datetime',
            'completed_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class, 'task_category_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_task_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_task_id');
    }

    public function recurrence(): HasOne
    {
        return $this->hasOne(TaskRecurrence::class);
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function scopeDueOn(Builder $query, string $date): Builder
    {
        return $query->whereDate('due_at', $date);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [TaskStatus::Pending->value, TaskStatus::InProgress->value]);
    }

    /**
     * Tugas terlewat: deadline sebelum awal hari ini di zona waktu pengguna,
     * sehingga tugas yang jatuh tempo hari ini tidak langsung dianggap terlambat.
     */
    public function scopeOverdue(Builder $query, mixed $before = null): Builder
    {
        return $query->open()
            ->whereNotNull('due_at')
            ->where('due_at', '<', $before ?? now());
    }

    /**
     * Tandai selesai. Timestamp penyelesaian lama tidak dihapus saat status diubah.
     */
    public function markCompleted(): void
    {
        $this->status = TaskStatus::Completed;
        $this->completed_at ??= now();
        $this->save();
    }
}
