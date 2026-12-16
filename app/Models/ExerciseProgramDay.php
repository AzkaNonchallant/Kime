<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('exercise_program_days')]
#[Fillable(['exercise_program_id', 'day_of_week', 'day_name', 'day_type', 'schedule_time', 'sort_order'])]
class ExerciseProgramDay extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(ExerciseProgram::class, 'exercise_program_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ExerciseProgramMovement::class, 'exercise_program_day_id')->orderBy('sort_order');
    }
}
