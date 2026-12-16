<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MoneyPrecisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_small_amounts_never_drift(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'name' => 'Cash',
            'type' => 'cash',
            'currency' => 'IDR',
            'current_balance' => '0.10',
        ]);
        Sanctum::actingAs($user);

        // 0.1 + 0.2 !== 0.3 di floating point; harus tetap eksak.
        foreach (['0.20', '0.10', '0.70', '0.30'] as $amount) {
            $this->postJson('/api/v1/transactions', [
                'type' => 'income',
                'wallet_id' => $wallet->id,
                'amount' => $amount,
                'occurred_at' => now()->toIso8601String(),
            ])->assertCreated();
        }

        $this->assertSame('1.40', (string) $wallet->fresh()->current_balance);
    }

    public function test_large_amounts_keep_every_cent(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'name' => 'Bank',
            'type' => 'bank',
            'currency' => 'IDR',
            'current_balance' => '999999999.99',
        ]);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'wallet_id' => $wallet->id,
            'amount' => '0.01',
            'occurred_at' => now()->toIso8601String(),
        ])->assertCreated()->json('id');

        $this->assertSame('999999999.98', (string) $wallet->fresh()->current_balance);

        $this->postJson("/api/v1/transactions/{$id}/reverse")->assertCreated();

        $this->assertSame('999999999.99', (string) $wallet->fresh()->current_balance);
    }

    public function test_mutation_ledger_reconciles_with_balance(): void
    {
        $user = User::factory()->create();
        $source = Wallet::create([
            'user_id' => $user->id,
            'name' => 'BCA',
            'type' => 'bank',
            'currency' => 'IDR',
            'current_balance' => '100000.25',
        ]);
        $target = Wallet::create([
            'user_id' => $user->id,
            'name' => 'Cash',
            'type' => 'cash',
            'currency' => 'IDR',
            'current_balance' => '0.75',
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/transactions', [
            'type' => 'transfer',
            'wallet_id' => $source->id,
            'destination_wallet_id' => $target->id,
            'amount' => '33333.33',
            'occurred_at' => now()->toIso8601String(),
        ])->assertCreated();

        $this->assertSame('66666.92', (string) $source->fresh()->current_balance);
        $this->assertSame('33334.08', (string) $target->fresh()->current_balance);

        // Rekonsiliasi: saldo awal + seluruh mutasi = saldo sekarang.
        foreach ([$source, $target] as $wallet) {
            $opening = (string) $wallet->current_balance;

            $sum = '0.00';
            foreach ($wallet->mutations()->get() as $mutation) {
                $sum = $mutation->direction === 'masuk'
                    ? bcadd($sum, (string) $mutation->amount, 2)
                    : bcsub($sum, (string) $mutation->amount, 2);
            }

            $this->assertSame(
                (string) $wallet->fresh()->current_balance,
                bcadd($opening, $sum, 2),
                'Saldo harus bisa direkonsiliasi dari mutasi.',
            );
        }

        // Transfer tidak dihitung sebagai pemasukan/pengeluaran.
        $this->assertSame(1, Transaction::where('transaction_type', 'transfer')->count());
        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('finance.income_today', '0.00')
            ->assertJsonPath('finance.expense_today', '0.00');
    }
}
