<?php

namespace App\Models;

use App\Enums\TransactionImportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'transaction_id',
    'source_type',
    'idempotency_key',
    'external_reference',
    'parsed_amount',
    'parsed_currency',
    'parsed_merchant',
    'parsed_transaction_at',
    'imported_at',
    'status',
    'confidence',
    'metadata',
])]
class TransactionImport extends Model
{
    protected function casts(): array
    {
        return [
            'status' => TransactionImportStatus::class,
            'parsed_amount' => 'decimal:2',
            'parsed_transaction_at' => 'datetime',
            'imported_at' => 'datetime',
            'confidence' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
