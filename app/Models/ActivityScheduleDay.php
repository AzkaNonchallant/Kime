<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('activity_schedule_days')]
#[Fillable(['activity_schedule_id', 'day_of_week'])]
class ActivityScheduleDay extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
        ];
    }
}
