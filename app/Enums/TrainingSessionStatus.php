<?php

namespace App\Enums;

enum TrainingSessionStatus: string
{
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Skipped = 'skipped';
    case RestDay = 'rest_day';
}
