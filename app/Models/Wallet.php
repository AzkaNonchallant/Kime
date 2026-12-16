<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('wallet')]
#[Fillable(['user_id', 'name', 'type', 'currency', 'beginning_balance', 'current_balance', 'active'])]
class Wallet extends Model
{
    protected function casts(): array
    {
        return [
            'beginning_balance' => 'decimal:2',
            'current_balance' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(Transaction::class, 'destination_wallet_id');
    }

    public function mutations(): HasMany
    {
        return $this->hasMany(WalletMutation::class);
    }
}
