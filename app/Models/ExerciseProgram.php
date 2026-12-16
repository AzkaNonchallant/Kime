<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Table('exercise_program')]
#[Fillable(['user_id', 'name', 'description', 'active'])]
class ExerciseProgram extends Model
{
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function days(): HasMany
    {
        return $this->hasMany(ExerciseProgramDay::class, 'exercise_program_id')->orderBy('day_of_week');
    }

    public function sessions(): HasManyThrough
    {
        return $this->hasManyThrough(
            TrainingSession::class,
            ExerciseProgramDay::class,
            'exercise_program_id',
            'exercise_program_day_id'
        );
    }
}
