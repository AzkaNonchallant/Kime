<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\TransactionImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransactionImportTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'source_type' => 'sms',
            'idempotency_key' => 'sms-2026-12-16-001',
            'external_reference' => 'BCA-001',
            'parsed_amount' => '25000',
            'parsed_currency' => 'idr',
            'parsed_merchant' => 'INDOMARET',
            'parsed_transaction_at' => '2026-12-16T09:15:00+07:00',
            'confidence' => '0.95',
            'metadata' => ['raw' => 'belanja 25000'],
        ], $overrides);
    }

    public function test_import_is_stored_as_pending_and_never_becomes_a_transaction_automatically(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/transaction-imports', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.parsed_amount', '25000.00')
            ->assertJsonPath('data.parsed_currency', 'IDR')
            ->assertJsonPath('data.transaction_id', null);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('wallet_mutations', 0);
    }

    public function test_repeated_import_with_same_idempotency_key_returns_existing_row(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $first = $this->postJson('/api/v1/transaction-imports', $this->payload())
            ->assertCreated()->json('data.id');

        $this->postJson('/api/v1/transaction-imports', $this->payload())
            ->assertOk()
            ->assertJsonPath('data.id', $first);

        $this->assertDatabaseCount('transaction_imports', 1);
    }

    public function test_user_can_edit_parsed_fields_before_confirming(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/transaction-imports', $this->payload())
            ->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/transaction-imports/{$id}", [
            'parsed_amount' => '30000',
            'parsed_merchant' => 'Indomaret Sudirman',
        ])->assertOk()
            ->assertJsonPath('data.parsed_amount', '30000.00')
            ->assertJsonPath('data.parsed_merchant', 'Indomaret Sudirman');
    }

    public function test_confirm_creates_transaction_and_mutations_once(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $wallet = $user->wallets()->create([
            'name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR',
            'beginning_balance' => '100000', 'current_balance' => '100000',
        ]);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/transaction-imports', $this->payload())
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'expense',
            'wallet_id' => $wallet->id,
            'category_id' => null,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'confirmed');

        $transaction = Transaction::first();
        $this->assertNotNull($transaction);
        $this->assertSame('expense', $transaction->transaction_type->value);
        $this->assertSame('25000.00', $transaction->amount);
        $this->assertSame('import', $transaction->source);
        $this->assertSame('INDOMARET', $transaction->merchant);
        $this->assertSame('75000.00', $wallet->fresh()->current_balance);

        // Import tertaut ke transaksi dan konfirmasi kedua ditolak.
        $this->assertSame($transaction->id, TransactionImport::find($id)->transaction_id);
        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'expense', 'wallet_id' => $wallet->id,
        ])->assertUnprocessable();
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_confidence_less_than_one_requires_user_to_supply_missing_amount(): void
    {
        $user = User::factory()->create();
        $wallet = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/transaction-imports', $this->payload([
            'parsed_amount' => null,
            'confidence' => '0.40',
        ]))->assertCreated()->json('data.id');

        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'expense', 'wallet_id' => $wallet->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'expense', 'wallet_id' => $wallet->id, 'amount' => '12000',
        ])->assertCreated();
    }

    public function test_transfer_import_writes_two_mutations_in_one_transaction(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $source = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR', 'current_balance' => '100000']);
        $target = $user->wallets()->create(['name' => 'Cash', 'type' => 'cash', 'currency' => 'IDR']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/transaction-imports', $this->payload([
            'parsed_amount' => '40000',
        ]))->assertCreated()->json('data.id');

        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'transfer',
            'wallet_id' => $source->id,
            'destination_wallet_id' => $target->id,
        ])->assertCreated();

        $this->assertSame('60000.00', $source->fresh()->current_balance);
        $this->assertSame('40000.00', $target->fresh()->current_balance);
        $this->assertDatabaseCount('wallet_mutations', 2);
    }

    public function test_other_users_cannot_touch_imports(): void
    {
        $owner = User::factory()->create();
        $ownerWallet = $owner->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/transaction-imports', $this->payload())->assertCreated()->json('data.id');

        $intruder = User::factory()->create();
        $intruderWallet = $intruder->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        Sanctum::actingAs($intruder);

        $this->getJson('/api/v1/transaction-imports')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/transaction-imports/{$id}")->assertForbidden();
        $this->patchJson("/api/v1/transaction-imports/{$id}", ['parsed_amount' => '1'])->assertForbidden();
        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'expense', 'wallet_id' => $intruderWallet->id,
        ])->assertForbidden();
        $this->deleteJson("/api/v1/transaction-imports/{$id}")->assertForbidden();
    }

    public function test_confirm_validates_wallet_ownership_and_currency(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $ownWallet = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        $foreignWallet = $other->wallets()->create(['name' => 'Privat', 'type' => 'bank', 'currency' => 'IDR']);
        $usdWallet = $user->wallets()->create(['name' => 'USD', 'type' => 'bank', 'currency' => 'USD']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/transaction-imports', $this->payload())->assertCreated()->json('data.id');

        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'expense', 'wallet_id' => $foreignWallet->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('wallet_id');

        $this->postJson("/api/v1/transaction-imports/{$id}/confirm", [
            'type' => 'transfer', 'wallet_id' => $ownWallet->id, 'destination_wallet_id' => $usdWallet->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('destination_wallet_id');
    }

    public function test_pending_import_can_be_rejected_or_deleted_but_confirmed_cannot(): void
    {
        $user = User::factory()->create();
        $wallet = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        Sanctum::actingAs($user);

        $rejectId = $this->postJson('/api/v1/transaction-imports', $this->payload(['idempotency_key' => 'k1']))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/transaction-imports/{$rejectId}/reject")
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $deleteId = $this->postJson('/api/v1/transaction-imports', $this->payload(['idempotency_key' => 'k2']))
            ->assertCreated()->json('data.id');
        $this->deleteJson("/api/v1/transaction-imports/{$deleteId}")->assertNoContent();

        $confirmedId = $this->postJson('/api/v1/transaction-imports', $this->payload(['idempotency_key' => 'k3']))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/transaction-imports/{$confirmedId}/confirm", [
            'type' => 'expense', 'wallet_id' => $wallet->id,
        ])->assertCreated();

        $this->deleteJson("/api/v1/transaction-imports/{$confirmedId}")->assertUnprocessable();
        $this->patchJson("/api/v1/transaction-imports/{$confirmedId}", ['parsed_amount' => '1'])->assertUnprocessable();
        $this->assertNotNull(TransactionImport::find($confirmedId));
    }

    public function test_idempotency_key_is_scoped_per_user(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        Sanctum::actingAs($a);
        $this->postJson('/api/v1/transaction-imports', $this->payload())->assertCreated();

        Sanctum::actingAs($b);
        $this->postJson('/api/v1/transaction-imports', $this->payload())->assertCreated();

        $this->assertDatabaseCount('transaction_imports', 2);
    }
}
