<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_mutations_are_listed_and_balance_is_reconcilable(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);
        $wallet = $user->wallets()->create([
            'name' => 'BCA',
            'type' => 'bank',
            'currency' => 'IDR',
            'beginning_balance' => '100000',
            'current_balance' => '100000',
        ]);
        $other = $user->wallets()->create(['name' => 'Cash', 'type' => 'cash', 'currency' => 'IDR']);

        $this->postJson('/api/v1/transactions', [
            'type' => 'income', 'wallet_id' => $wallet->id, 'amount' => '25000',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
        ])->assertCreated();

        $this->postJson('/api/v1/transactions', [
            'type' => 'expense', 'wallet_id' => $wallet->id, 'amount' => '10000',
            'occurred_at' => '2026-12-16T12:00:00+07:00',
        ])->assertCreated();

        $this->postJson('/api/v1/transactions', [
            'type' => 'transfer', 'wallet_id' => $wallet->id, 'destination_wallet_id' => $other->id,
            'amount' => '5000', 'occurred_at' => '2026-12-16T13:00:00+07:00',
        ])->assertCreated();

        $this->getJson("/api/v1/wallets/{$wallet->id}/mutations")
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $response = $this->getJson("/api/v1/wallets/{$wallet->id}/reconcile")->assertOk();

        $response->assertJsonPath('data.beginning_balance', '100000.00')
            ->assertJsonPath('data.mutations_in', '25000.00')
            ->assertJsonPath('data.mutations_out', '15000.00')
            ->assertJsonPath('data.computed_balance', '110000.00')
            ->assertJsonPath('data.stored_balance', '110000.00')
            ->assertJsonPath('data.difference', '0.00')
            ->assertJsonPath('data.matches', true);

        $this->assertSame('110000.00', $wallet->fresh()->current_balance);
    }

    public function test_transfer_is_neither_income_nor_expense(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);
        $source = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR', 'current_balance' => '50000']);
        $target = $user->wallets()->create(['name' => 'Cash', 'type' => 'cash', 'currency' => 'IDR']);

        $this->postJson('/api/v1/transactions', [
            'type' => 'transfer', 'wallet_id' => $source->id, 'destination_wallet_id' => $target->id,
            'amount' => '20000', 'occurred_at' => '2026-12-16T10:00:00+07:00',
        ])->assertCreated();

        // Dua mutasi, satu keluar dan satu masuk, dengan nominal sama.
        $this->assertDatabaseCount('wallet_mutations', 2);
        $this->assertSame('30000.00', $source->fresh()->current_balance);
        $this->assertSame('20000.00', $target->fresh()->current_balance);

        // Dashboard tidak menghitung transfer sebagai pemasukan/pengeluaran.
        $this->getJson('/api/v1/dashboard?date=2026-12-16')
            ->assertOk()
            ->assertJsonPath('finance.income_today', '0.00')
            ->assertJsonPath('finance.expense_today', '0.00')
            ->assertJsonPath('finance.total_balance', '50000.00');
    }

    public function test_reconcile_flags_drifted_balance(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $wallet = $user->wallets()->create([
            'name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR',
            'beginning_balance' => '1000', 'current_balance' => '1000',
        ]);

        $this->postJson('/api/v1/transactions', [
            'type' => 'income', 'wallet_id' => $wallet->id, 'amount' => '500',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
        ])->assertCreated();

        // Simulasi saldo cache yang menyimpang dari ledger.
        $wallet->newQuery()->whereKey($wallet->id)->update(['current_balance' => '9999']);

        $this->getJson("/api/v1/wallets/{$wallet->id}/reconcile")
            ->assertOk()
            ->assertJsonPath('data.computed_balance', '1500.00')
            ->assertJsonPath('data.stored_balance', '9999.00')
            ->assertJsonPath('data.difference', '8499.00')
            ->assertJsonPath('data.matches', false);
    }

    public function test_reconcile_is_scoped_to_the_owner(): void
    {
        $owner = User::factory()->create();
        $wallet = $owner->wallets()->create(['name' => 'Privat', 'type' => 'bank']);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/wallets/{$wallet->id}/reconcile")->assertForbidden();
        $this->getJson("/api/v1/wallets/{$wallet->id}/mutations")->assertForbidden();
    }

    public function test_reversal_restores_the_ledger_exactly(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $wallet = $user->wallets()->create([
            'name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR',
            'beginning_balance' => '1000', 'current_balance' => '1000',
        ]);

        $id = $this->postJson('/api/v1/transactions', [
            'type' => 'expense', 'wallet_id' => $wallet->id, 'amount' => '250',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
        ])->assertCreated()->json('id');

        $this->postJson("/api/v1/transactions/{$id}/reverse")->assertCreated();

        // Saldo kembali ke awal; mutasi asli tetap ada sebagai histori.
        $this->assertSame('1000.00', $wallet->fresh()->current_balance);
        $this->assertDatabaseCount('wallet_mutations', 2);

        $this->getJson("/api/v1/wallets/{$wallet->id}/reconcile")
            ->assertOk()
            ->assertJsonPath('data.matches', true)
            ->assertJsonPath('data.computed_balance', '1000.00');
    }
}
