<?php

namespace App\Models;

use App\Enums\TrainingSessionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'exercise_program_day_id',
    'session_name',
    'scheduled_date',
    'scheduled_time',
    'status',
    'started_at',
    'completed_at',
    'duration_seconds',
    'notes',
])]
class TrainingSession extends Model
{
    protected $attributes = [
        'status' => 'scheduled',
    ];

    protected function casts(): array
    {
        return [
            'status' => TrainingSessionStatus::class,
            'scheduled_date' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function programDay(): BelongsTo
    {
        return $this->belongsTo(ExerciseProgramDay::class, 'exercise_program_day_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(TrainingSessionMovement::class, 'training_session_id')->orderBy('sort_order');
    }

    public function isScheduled(): bool
    {
        return $this->status === TrainingSessionStatus::Scheduled;
    }
}
