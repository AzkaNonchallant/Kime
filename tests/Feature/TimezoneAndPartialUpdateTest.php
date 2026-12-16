<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TimezoneAndPartialUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function userWithWallet(string $zone = 'Asia/Jakarta'): array
    {
        $user = User::factory()->create(['time_zone' => $zone]);
        $wallet = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank']);

        Sanctum::actingAs($user);

        return [$user, $wallet];
    }

    public function test_calendar_returns_events_in_the_users_timezone(): void
    {
        [$user, $wallet] = $this->userWithWallet();

        // 2026-12-15 18:00 UTC == 2026-12-16 01:00 WIB
        $user->transactions()->create([
            'wallet_id' => $wallet->id,
            'transaction_type' => 'income',
            'amount' => 100000,
            'transaction_at' => '2026-12-15 18:00:00',
        ]);

        $response = $this->getJson('/api/v1/calendar/events?from=2026-12-16&to=2026-12-16')->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.date', '2026-12-16')
            ->assertJsonPath('data.0.amount', '100000.00');

        $this->assertTrue(
            Carbon::parse($response->json('data.0.starts_at'))->equalTo('2026-12-16T01:00:00+07:00')
        );
    }

    public function test_calendar_does_not_leak_events_into_the_previous_day(): void
    {
        [$user, $wallet] = $this->userWithWallet();

        // 2026-12-16 20:00 UTC == 2026-12-17 03:00 WIB
        $user->transactions()->create([
            'wallet_id' => $wallet->id,
            'transaction_type' => 'expense',
            'amount' => 5000,
            'transaction_at' => '2026-12-16 20:00:00',
        ]);

        $this->getJson('/api/v1/calendar/events?from=2026-12-16&to=2026-12-16')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_dashboard_counts_the_users_local_day(): void
    {
        [$user, $wallet] = $this->userWithWallet();

        $user->transactions()->create([
            'wallet_id' => $wallet->id,
            'transaction_type' => 'income',
            'amount' => 100000,
            'transaction_at' => '2026-12-15 18:00:00', // 16 Des 01:00 WIB
        ]);

        $this->getJson('/api/v1/dashboard?date=2026-12-16')
            ->assertOk()
            ->assertJsonPath('finance.income_today', '100000.00');

        $this->getJson('/api/v1/dashboard?date=2026-12-15')
            ->assertOk()
            ->assertJsonPath('finance.income_today', '0.00');
    }

    public function test_index_date_filter_is_applied_in_the_users_timezone(): void
    {
        [$user, $wallet] = $this->userWithWallet();

        $user->transactions()->create([
            'wallet_id' => $wallet->id,
            'transaction_type' => 'expense',
            'amount' => 5000,
            'transaction_at' => '2026-12-16 20:00:00', // 17 Des 03:00 WIB
        ]);

        $this->getJson('/api/v1/transactions?from=2026-12-17&to=2026-12-17')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/transactions?from=2026-12-16&to=2026-12-16')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_patch_only_updates_the_given_fields(): void
    {
        [$user, $wallet] = $this->userWithWallet();

        $id = $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'wallet_id' => $wallet->id,
            'amount' => '10000',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
        ])->assertCreated()->json('id');

        $this->patchJson("/api/v1/transactions/{$id}", ['note' => 'cuma catatan'])
            ->assertOk()
            ->assertJsonPath('note', 'cuma catatan')
            ->assertJsonPath('amount', '10000.00')
            ->assertJsonPath('type', 'expense');

        $this->assertSame('-10000.00', $wallet->fresh()->current_balance);
    }

    public function test_changing_a_transfer_into_expense_restores_the_destination_wallet(): void
    {
        [$user, $from] = $this->userWithWallet();
        $to = Wallet::create(['user_id' => $user->id, 'name' => 'Gopay', 'type' => 'ewallet']);

        $id = $this->postJson('/api/v1/transactions', [
            'type' => 'transfer',
            'wallet_id' => $from->id,
            'destination_wallet_id' => $to->id,
            'amount' => '10000',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
        ])->assertCreated()->json('id');

        $this->assertSame('10000.00', $to->fresh()->current_balance);

        $this->putJson("/api/v1/transactions/{$id}", [
            'type' => 'expense',
            'wallet_id' => $from->id,
            'amount' => '10000',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
        ])->assertOk()->assertJsonPath('destination_wallet_id', null);

        $this->assertSame('-10000.00', $from->fresh()->current_balance);
        $this->assertSame('0.00', $to->fresh()->current_balance);
        $this->assertDatabaseCount('wallet_mutations', 1);
    }
}
