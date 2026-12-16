<?php

namespace App\Models;

use App\Enums\ActivityLogStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['activity_id', 'date', 'status', 'notes', 'assessed_at'])]
class ActivityLog extends Model
{
    protected $attributes = [
        'status' => 'not_evaluated',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'status' => ActivityLogStatus::class,
            'assessed_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
}
