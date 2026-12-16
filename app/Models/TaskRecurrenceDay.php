<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('task_recurrence_days')]
#[Fillable(['task_recurrence_id', 'day_of_week'])]
class TaskRecurrenceDay extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
        ];
    }

    public function recurrence(): BelongsTo
    {
        return $this->belongsTo(TaskRecurrence::class, 'task_recurrence_id');
    }
}
