<?php

namespace App\Enums;

enum ActivityLogStatus: string
{
    case Success = 'success';
    case Failed = 'failed';
    case NotEvaluated = 'not_evaluated';
    case Skipped = 'skipped';
}
