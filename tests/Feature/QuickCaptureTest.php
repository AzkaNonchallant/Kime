<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuickCaptureTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_todo_needs_only_a_title(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/quick/todo', ['title' => 'Beli susu'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Beli susu')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.due_at', null);

        $this->assertSame(1, Task::count());
    }

    public function test_quick_todo_interprets_naive_due_date_in_user_timezone(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/quick/todo', [
            'title' => 'Rapat',
            'due_at' => '2026-12-16 09:00:00',
        ])->assertCreated()->json('data.id');

        // 09:00 WIB = 02:00 UTC.
        $this->assertSame('2026-12-16 02:00:00', Task::find($id)->getRawOriginal('due_at'));
        $this->postJson('/api/v1/quick/todo', [])->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_quick_finance_uses_the_single_active_wallet_automatically(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $wallet = $user->wallets()->create([
            'name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR',
            'beginning_balance' => '100000', 'current_balance' => '100000',
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/quick/finance', [
            'type' => 'expense',
            'amount' => '15000',
            'note' => 'Kopi',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'expense')
            ->assertJsonPath('data.wallet_id', $wallet->id)
            ->assertJsonPath('data.amount', '15000.00');

        $this->assertSame('85000.00', $wallet->fresh()->current_balance);
        $this->assertSame('quick_capture', $wallet->fresh()->transactions()->first()->source);
    }

    public function test_quick_finance_requires_wallet_when_multiple_are_active(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        $user->wallets()->create(['name' => 'Cash', 'type' => 'cash', 'currency' => 'IDR']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/quick/finance', [
            'type' => 'expense', 'amount' => '15000',
        ])->assertUnprocessable()->assertJsonValidationErrors('wallet_id');
    }

    public function test_quick_transfer_needs_destination_and_creates_two_mutations(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $source = $user->wallets()->create([
            'name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR',
            'beginning_balance' => '50000', 'current_balance' => '50000',
        ]);
        $target = $user->wallets()->create(['name' => 'Cash', 'type' => 'cash', 'currency' => 'IDR']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/quick/finance', [
            'type' => 'transfer', 'amount' => '20000', 'wallet_id' => $source->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('destination_wallet_id');

        $this->postJson('/api/v1/quick/finance', [
            'type' => 'transfer', 'amount' => '20000',
            'wallet_id' => $source->id, 'destination_wallet_id' => $target->id,
        ])->assertCreated();

        $this->assertSame('30000.00', $source->fresh()->current_balance);
        $this->assertSame('20000.00', $target->fresh()->current_balance);
        $this->assertDatabaseCount('wallet_mutations', 2);
    }

    public function test_quick_finance_is_idempotent_and_rejects_foreign_wallet(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $wallet = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        $foreign = User::factory()->create()->wallets()->create(['name' => 'Lain', 'type' => 'bank', 'currency' => 'IDR']);
        Sanctum::actingAs($user);

        $payload = [
            'type' => 'income', 'amount' => '10000',
            'wallet_id' => $wallet->id, 'idempotency_key' => 'shortcut-001',
        ];

        $id = $this->postJson('/api/v1/quick/finance', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/quick/finance', $payload)
            ->assertOk()->assertJsonPath('data.id', $id);

        $this->assertDatabaseCount('transactions', 1);

        $this->postJson('/api/v1/quick/finance', [
            'type' => 'expense', 'amount' => '5000', 'wallet_id' => $foreign->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('wallet_id');
    }

    public function test_quick_capture_requires_authentication(): void
    {
        $this->postJson('/api/v1/quick/todo', ['title' => 'X'])->assertUnauthorized();
        $this->postJson('/api/v1/quick/finance', ['type' => 'expense', 'amount' => '1'])->assertUnauthorized();
    }
}
