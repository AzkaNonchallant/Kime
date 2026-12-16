<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('exercise_program_movements')]
#[Fillable([
    'exercise_program_day_id',
    'exercise_movement_id',
    'sort_order',
    'target_sets',
    'target_reps',
    'rest_seconds',
    'notes',
])]
class ExerciseProgramMovement extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'target_sets' => 'integer',
            'rest_seconds' => 'integer',
        ];
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(ExerciseProgramDay::class, 'exercise_program_day_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(ExerciseMovement::class, 'exercise_movement_id');
    }
}
