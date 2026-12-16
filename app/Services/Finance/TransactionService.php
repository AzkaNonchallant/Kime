<?php

namespace App\Services\Finance;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Satu jalur pembuatan transaksi untuk input manual, quick capture, dan import.
 *
 * Transaksi dan seluruh mutasi dompet selalu berada dalam satu DB transaction.
 */
class TransactionService
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * @param  array<string, mixed>  $attributes  kolom siap simpan (sudah UTC)
     */
    public function record(User $user, array $attributes, ?string $idempotencyKey = null): Transaction
    {
        if ($idempotencyKey && ($existing = $this->find($user, $idempotencyKey))) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($user, $attributes, $idempotencyKey) {
                $transaction = $user->transactions()->create([
                    ...$attributes,
                    'idempotency_key' => $idempotencyKey,
                    'status' => 'confirmed',
                ]);

                $this->ledger->apply($transaction);

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Dua request bersamaan membawa kunci yang sama: kembalikan yang menang.
            if ($idempotencyKey && ($existing = $this->find($user, $idempotencyKey))) {
                return $existing;
            }

            throw $e;
        }
    }

    public function find(User $user, string $idempotencyKey): ?Transaction
    {
        return $user->transactions()
            ->with('category')
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }
}
