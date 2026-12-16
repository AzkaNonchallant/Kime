<?php

namespace App\Services\Finance;

use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\WalletMutation;
use App\Support\Money;

/**
 * Satu-satunya tempat yang mengubah saldo dompet.
 *
 * Transaksi dan mutasi selalu dibuat di dalam DB transaction pemanggil, dan
 * semua aritmetika memakai Money (bcmath) agar tidak pernah menyentuh float.
 */
class LedgerService
{
    /**
     * Catat mutasi dompet dan sesuaikan saldo sesuai jenis transaksi.
     */
    public function apply(Transaction $transaction): void
    {
        $amount = Money::format((string) $transaction->amount);

        $legs = match ($transaction->transaction_type->value) {
            'income' => [[$transaction->wallet_id, WalletMutation::IN, $amount]],
            'expense' => [[$transaction->wallet_id, WalletMutation::OUT, $amount]],
            'transfer' => [
                [$transaction->wallet_id, WalletMutation::OUT, $amount],
                [$transaction->destination_wallet_id, WalletMutation::IN, $amount],
            ],
        };

        foreach ($legs as [$walletId, $direction, $legAmount]) {
            $wallet = Wallet::lockForUpdate()->findOrFail($walletId);

            $balance = $direction === WalletMutation::IN
                ? Money::add((string) $wallet->current_balance, $legAmount)
                : Money::sub((string) $wallet->current_balance, $legAmount);

            $wallet->update(['current_balance' => $balance]);

            $transaction->mutations()->create([
                'wallet_id' => $walletId,
                'direction' => $direction,
                'amount' => $legAmount,
                'balance_after' => $balance,
            ]);
        }
    }

    /**
     * Pulihkan saldo dari mutasi lalu hapus mutasinya (dipakai untuk koreksi).
     */
    public function revert(Transaction $transaction): void
    {
        foreach ($transaction->mutations()->get() as $mutation) {
            $wallet = Wallet::lockForUpdate()->findOrFail($mutation->wallet_id);

            $balance = $mutation->direction === WalletMutation::IN
                ? Money::sub((string) $wallet->current_balance, (string) $mutation->amount)
                : Money::add((string) $wallet->current_balance, (string) $mutation->amount);

            $wallet->update(['current_balance' => $balance]);
        }

        $transaction->mutations()->delete();
    }

    /**
     * Rekonsiliasi: saldo awal + seluruh mutasi harus sama dengan saldo tersimpan.
     *
     * @return array{
     *     wallet_id: int,
     *     currency: string,
     *     beginning_balance: string,
     *     mutations_in: string,
     *     mutations_out: string,
     *     computed_balance: string,
     *     stored_balance: string,
     *     difference: string,
     *     matches: bool
     * }
     */
    public function reconcile(Wallet $wallet): array
    {
        $mutations = $wallet->mutations()
            ->selectRaw('direction, sum(amount) as total')
            ->groupBy('direction')
            ->pluck('total', 'direction');

        $in = Money::format((string) ($mutations[WalletMutation::IN] ?? '0'));
        $out = Money::format((string) ($mutations[WalletMutation::OUT] ?? '0'));

        $computed = Money::sub(Money::add((string) $wallet->beginning_balance, $in), $out);
        $stored = Money::format((string) $wallet->current_balance);
        $difference = Money::sub($stored, $computed);

        return [
            'wallet_id' => $wallet->id,
            'currency' => $wallet->currency,
            'beginning_balance' => Money::format((string) $wallet->beginning_balance),
            'mutations_in' => $in,
            'mutations_out' => $out,
            'computed_balance' => $computed,
            'stored_balance' => $stored,
            'difference' => $difference,
            'matches' => $difference === '0.00',
        ];
    }
}
