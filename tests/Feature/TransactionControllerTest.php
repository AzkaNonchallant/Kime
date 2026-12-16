<?php

namespace Tests\Feature;

use App\Models\FinanceCategory;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransactionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_income_and_updates_wallet_balance(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'current_balance' => 1000]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/transactions', [
            'type' => 'income',
            'wallet_id' => $wallet->id,
            'amount' => '25000',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
            'note' => 'Gaji',
        ]);

        $response->assertCreated()
            ->assertJsonPath('type', 'income')
            ->assertJsonPath('currency', 'IDR');

        $this->assertTrue(
            Carbon::parse($response->json('occurred_at'))->equalTo('2026-12-16T09:00:00+07:00')
        );

        $this->assertSame('26000.00', $wallet->fresh()->current_balance);
        $this->assertDatabaseHas('wallet_mutations', [
            'wallet_id' => $wallet->id,
            'direction' => 'masuk',
            'balance_after' => 26000,
        ]);
    }

    public function test_transfer_moves_money_between_wallets(): void
    {
        $user = User::factory()->create();
        $from = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'current_balance' => 100000]);
        $to = Wallet::create(['user_id' => $user->id, 'name' => 'Gopay', 'type' => 'ewallet']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/transactions', [
            'type' => 'transfer',
            'wallet_id' => $from->id,
            'destination_wallet_id' => $to->id,
            'amount' => '40000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('destination_wallet_id', $to->id);

        $this->assertSame('60000.00', $from->fresh()->current_balance);
        $this->assertSame('40000.00', $to->fresh()->current_balance);
    }

    public function test_transfer_requires_destination_wallet(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/transactions', [
            'type' => 'transfer',
            'wallet_id' => $wallet->id,
            'amount' => '10000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('destination_wallet_id');
    }

    public function test_it_rejects_foreign_wallet(): void
    {
        $user = User::factory()->create();
        $other = Wallet::create(['user_id' => User::factory()->create()->id, 'name' => 'BCA', 'type' => 'bank']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'wallet_id' => $other->id,
            'amount' => '10000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('wallet_id');
    }

    public function test_update_and_delete_keep_balance_consistent(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'current_balance' => 50000]);
        $category = FinanceCategory::create(['user_id' => $user->id, 'name' => 'Makan', 'type' => 'expense']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'wallet_id' => $wallet->id,
            'amount' => '20000',
            'occurred_at' => now()->toIso8601String(),
        ])->json('id');

        $this->assertSame('30000.00', $wallet->fresh()->current_balance);

        $this->putJson("/api/v1/transactions/{$id}", [
            'type' => 'expense',
            'wallet_id' => $wallet->id,
            'category_id' => $category->id,
            'amount' => '15000',
            'occurred_at' => now()->toIso8601String(),
            'note' => 'Makan siang',
        ])->assertOk()->assertJsonPath('category_id', $category->id);

        $this->assertSame('35000.00', $wallet->fresh()->current_balance);
        $this->assertDatabaseCount('wallet_mutations', 1);

        // Transaksi terkonfirmasi tidak boleh dihapus diam-diam.
        $this->deleteJson("/api/v1/transactions/{$id}")->assertUnprocessable();

        $this->assertSame('35000.00', $wallet->fresh()->current_balance);

        $this->postJson("/api/v1/transactions/{$id}/reverse")
            ->assertCreated()
            ->assertJsonPath('source', 'reversal');

        $this->assertSame('50000.00', $wallet->fresh()->current_balance);
        $this->assertDatabaseHas('transactions', ['id' => $id, 'status' => 'reversed']);
    }
}
