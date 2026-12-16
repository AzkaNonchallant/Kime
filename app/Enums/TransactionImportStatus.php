<?php

namespace App\Enums;

enum TransactionImportStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
}
