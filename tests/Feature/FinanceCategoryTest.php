<?php

namespace Tests\Feature;

use App\Models\FinanceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinanceCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_list_and_update_categories(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $income = $this->postJson('/api/v1/finance-categories', [
            'name' => 'Gaji',
            'type' => 'income',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Gaji')
            ->assertJsonPath('data.type', 'income')
            ->assertJsonPath('data.active', true)
            ->json('data');

        $this->postJson('/api/v1/finance-categories', [
            'name' => 'Makan',
            'type' => 'expense',
            'icon' => 'utensils',
        ])->assertCreated();

        $this->getJson('/api/v1/finance-categories')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/finance-categories?type=expense')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Makan');

        $this->patchJson("/api/v1/finance-categories/{$income['id']}", ['name' => 'Bonus'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Bonus')
            ->assertJsonPath('data.type', 'income');
    }

    public function test_name_must_be_unique_per_user_and_type(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/finance-categories', ['name' => 'Lain', 'type' => 'expense'])
            ->assertCreated();

        // Nama sama, jenis sama: ditolak.
        $this->postJson('/api/v1/finance-categories', ['name' => 'Lain', 'type' => 'expense'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        // Nama sama, jenis beda: boleh.
        $this->postJson('/api/v1/finance-categories', ['name' => 'Lain', 'type' => 'income'])
            ->assertCreated();

        // Pengguna lain boleh memakai nama yang sama.
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/finance-categories', ['name' => 'Lain', 'type' => 'expense'])
            ->assertCreated();
    }

    public function test_update_can_keep_its_own_name_but_not_take_anothers(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $first = $user->financeCategories()->create(['name' => 'Transport', 'type' => 'expense']);
        $second = $user->financeCategories()->create(['name' => 'Belanja', 'type' => 'expense']);

        $this->patchJson("/api/v1/finance-categories/{$first->id}", ['name' => 'Transport'])
            ->assertOk();

        $this->patchJson("/api/v1/finance-categories/{$first->id}", ['name' => 'Belanja'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertSame('Transport', $first->fresh()->name);
        $this->assertSame('Belanja', $second->fresh()->name);
    }

    public function test_transfer_type_is_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/finance-categories', ['name' => 'Pindah', 'type' => 'transfer'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $category = $user->financeCategories()->create(['name' => 'Makan', 'type' => 'expense']);

        $this->patchJson("/api/v1/finance-categories/{$category->id}", ['type' => 'transfer'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    public function test_category_used_by_transaction_is_deactivated_not_deleted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $wallet = $user->wallets()->create(['name' => 'Kas', 'type' => 'cash', 'currency' => 'IDR']);
        $category = $user->financeCategories()->create(['name' => 'Makan', 'type' => 'expense']);

        $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'category_id' => $category->id,
            'wallet_id' => $wallet->id,
            'amount' => '25000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertCreated();

        $this->deleteJson("/api/v1/finance-categories/{$category->id}")
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertNotNull(FinanceCategory::find($category->id));
        $this->assertFalse($category->fresh()->active);
    }

    public function test_unused_category_is_hard_deleted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $category = $user->financeCategories()->create(['name' => 'Sementara', 'type' => 'expense']);

        $this->deleteJson("/api/v1/finance-categories/{$category->id}")->assertNoContent();

        $this->assertNull(FinanceCategory::find($category->id));
    }

    public function test_users_cannot_read_or_modify_other_users_categories(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $category = $owner->financeCategories()->create(['name' => 'Privat', 'type' => 'expense']);
        Sanctum::actingAs($intruder);

        $this->getJson('/api/v1/finance-categories')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/finance-categories/{$category->id}")->assertForbidden();
        $this->patchJson("/api/v1/finance-categories/{$category->id}", ['name' => 'Hack'])->assertForbidden();
        $this->deleteJson("/api/v1/finance-categories/{$category->id}")->assertForbidden();

        // Kategori pengguna lain tidak bisa dipakai pada transaksi.
        $wallet = $intruder->wallets()->create(['name' => 'Kas', 'type' => 'cash', 'currency' => 'IDR']);
        $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'category_id' => $category->id,
            'wallet_id' => $wallet->id,
            'amount' => '1000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');

        $this->assertSame('Privat', $category->fresh()->name);
    }

    public function test_global_categories_are_listed_and_usable_but_not_editable(): void
    {
        $global = FinanceCategory::create(['user_id' => null, 'name' => 'Konsumsi', 'type' => 'expense']);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/finance-categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $global->id);

        $this->getJson("/api/v1/finance-categories/{$global->id}")->assertOk();
        $this->patchJson("/api/v1/finance-categories/{$global->id}", ['name' => 'Ubah'])->assertForbidden();
        $this->deleteJson("/api/v1/finance-categories/{$global->id}")->assertForbidden();

        $wallet = $user->wallets()->create(['name' => 'Kas', 'type' => 'cash', 'currency' => 'IDR']);
        $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'category_id' => $global->id,
            'wallet_id' => $wallet->id,
            'amount' => '5000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertCreated();
    }

    public function test_index_includes_transactions_count(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $wallet = $user->wallets()->create(['name' => 'Kas', 'type' => 'cash', 'currency' => 'IDR']);
        $category = $user->financeCategories()->create(['name' => 'Makan', 'type' => 'expense']);

        $this->postJson('/api/v1/transactions', [
            'type' => 'expense',
            'category_id' => $category->id,
            'wallet_id' => $wallet->id,
            'amount' => '15000',
            'occurred_at' => now()->toIso8601String(),
        ])->assertCreated();

        $this->getJson('/api/v1/finance-categories')
            ->assertOk()
            ->assertJsonPath('data.0.transactions_count', 1);

        $this->getJson("/api/v1/finance-categories/{$category->id}")
            ->assertOk()
            ->assertJsonPath('data.transactions_count', 1);
    }
}
