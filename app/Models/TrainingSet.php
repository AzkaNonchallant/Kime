<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('training_sets')]
#[Fillable([
    'training_session_movement_id',
    'set_number',
    'weight',
    'reps',
    'completed',
    'completed_at',
    'notes',
])]
class TrainingSet extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'set_number' => 'integer',
            'weight' => 'decimal:2',
            'reps' => 'integer',
            'completed' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(TrainingSessionMovement::class, 'training_session_movement_id');
    }
}
