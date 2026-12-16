<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['task_id', 'frequency', 'repeat_interval', 'start_date', 'end_date', 'next_at'])]
class TaskRecurrence extends Model
{
    protected function casts(): array
    {
        return [
            'repeat_interval' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'next_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
