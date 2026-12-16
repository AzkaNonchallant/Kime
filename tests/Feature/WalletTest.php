<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_defaults_balance_and_validates_currency_format(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $wallet = $this->postJson('/api/v1/wallets', [
            'name' => 'GoPay',
            'type' => 'ewallet',
        ])->assertCreated()
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.beginning_balance', '0.00')
            ->assertJsonPath('data.current_balance', '0.00')
            ->json('data');

        $this->assertSame('IDR', $wallet['currency']);

        $this->postJson('/api/v1/wallets', ['name' => 'X', 'type' => 'bank', 'currency' => 'RUPIAH'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency');
    }

    public function test_wallet_with_history_is_deactivated_not_deleted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $source = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR', 'current_balance' => '1000']);
        $target = $user->wallets()->create(['name' => 'Cash', 'type' => 'cash', 'currency' => 'IDR', 'current_balance' => '0']);

        $this->postJson('/api/v1/transactions', [
            'type' => 'transfer',
            'wallet_id' => $source->id,
            'destination_wallet_id' => $target->id,
            'amount' => '100',
            'occurred_at' => now()->toIso8601String(),
        ])->assertCreated();

        // Dompet tujuan hanya muncul sebagai destination_wallet_id.
        $this->deleteJson("/api/v1/wallets/{$target->id}")
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertNotNull(Wallet::find($target->id));
        $this->assertFalse($target->fresh()->active);
    }

    public function test_unused_wallet_is_hard_deleted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $wallet = $user->wallets()->create(['name' => 'Kosong', 'type' => 'cash']);

        $this->deleteJson("/api/v1/wallets/{$wallet->id}")->assertNoContent();

        $this->assertNull(Wallet::find($wallet->id));
    }

    public function test_users_cannot_read_or_modify_other_users_wallets(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $wallet = $owner->wallets()->create(['name' => 'Privat', 'type' => 'bank']);
        Sanctum::actingAs($intruder);

        $this->getJson('/api/v1/wallets')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/wallets/{$wallet->id}")->assertForbidden();
        $this->patchJson("/api/v1/wallets/{$wallet->id}", ['name' => 'Hack'])->assertForbidden();
        $this->deleteJson("/api/v1/wallets/{$wallet->id}")->assertForbidden();

        // Wallet milik pengguna lain tidak bisa dipakai sebagai sumber transaksi.
        $this->postJson('/api/v1/transactions', [
            'type' => 'income',
            'wallet_id' => $wallet->id,
            'amount' => '1000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('wallet_id');

        $this->assertSame('Privat', $wallet->fresh()->name);
    }
}
