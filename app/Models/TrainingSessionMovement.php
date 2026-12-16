<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('training_session_movements')]
#[Fillable([
    'training_session_id',
    'exercise_movement_id',
    'movement_name',
    'sort_order',
    'notes',
])]
class TrainingSessionMovement extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(ExerciseMovement::class, 'exercise_movement_id');
    }

    public function sets(): HasMany
    {
        return $this->hasMany(TrainingSet::class, 'training_session_movement_id')->orderBy('set_number');
    }
}
