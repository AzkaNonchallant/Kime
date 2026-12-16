<?php

namespace App\Models;

use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'finance_category_id',
    'wallet_id',
    'destination_wallet_id',
    'transaction_type',
    'status',
    'amount',
    'currency',
    'merchant',
    'transaction_at',
    'source',
    'idempotency_key',
    'notes',
])]
class Transaction extends Model
{
    protected $attributes = [
        'status' => 'confirmed',
        'source' => 'manual',
        'currency' => 'IDR',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'amount' => 'decimal:2',
            'transaction_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'finance_category_id');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function destinationWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'destination_wallet_id');
    }

    public function mutations(): HasMany
    {
        return $this->hasMany(WalletMutation::class);
    }

    public function import(): HasOne
    {
        return $this->hasOne(TransactionImport::class);
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', 'confirmed');
    }

    public function isTransfer(): bool
    {
        return $this->transaction_type === TransactionType::Transfer;
    }
}
