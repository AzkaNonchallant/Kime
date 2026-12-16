<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('exercise_movement')]
#[Fillable(['user_id', 'name', 'body_part', 'tools', 'instruction', 'active'])]
class ExerciseMovement extends Model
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

    public function programMovements(): HasMany
    {
        return $this->hasMany(ExerciseProgramMovement::class);
    }

    public function sessionMovements(): HasMany
    {
        return $this->hasMany(TrainingSessionMovement::class);
    }
}
