<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_aggregates_every_module_from_source_tables(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $wallet = $user->wallets()->create(['name' => 'BCA', 'type' => 'bank', 'currency' => 'IDR']);
        $category = $user->financeCategories()->create(['name' => 'Makan', 'type' => 'expense']);
        Sanctum::actingAs($user);

        $user->tasks()->create(['title' => 'A', 'due_at' => '2026-12-16 10:00:00']);
        $user->tasks()->create(['title' => 'B', 'due_at' => '2026-12-16 11:00:00', 'completed_at' => '2026-12-16 11:30:00']);

        $activity = $user->activities()->create(['name' => 'Lari']);
        $activity->logs()->create(['date' => '2026-12-16', 'status' => 'success']);
        $activity->logs()->create(['date' => '2026-12-15', 'status' => 'failed']);

        $session = $user->trainingSessions()->create([
            'session_name' => 'Push', 'scheduled_date' => '2026-12-16', 'status' => 'completed',
        ]);
        $bench = $user->exerciseMovements()->create(['name' => 'Bench']);
        $movement = $session->movements()->create([
            'exercise_movement_id' => $bench->id, 'movement_name' => 'Bench', 'sort_order' => 0,
        ]);
        $movement->sets()->create(['set_number' => 1, 'weight' => '60.00', 'reps' => 10, 'completed' => true]);
        $movement->sets()->create(['set_number' => 2, 'weight' => '60.00', 'reps' => 8, 'completed' => false]);

        $this->postJson('/api/v1/transactions', [
            'type' => 'income', 'wallet_id' => $wallet->id, 'amount' => '500000',
            'occurred_at' => '2026-12-16T09:00:00+07:00',
        ])->assertCreated();

        $this->postJson('/api/v1/transactions', [
            'type' => 'expense', 'wallet_id' => $wallet->id, 'amount' => '75000',
            'category_id' => $category->id, 'occurred_at' => '2026-12-16T12:00:00+07:00',
        ])->assertCreated();

        $this->getJson('/api/v1/analytics?from=2026-12-15&to=2026-12-16')
            ->assertOk()
            ->assertJsonPath('tasks.total', 2)
            ->assertJsonPath('tasks.completed', 1)
            ->assertJsonPath('tasks.completion_rate', 0.5)
            ->assertJsonPath('activities.total', 2)
            ->assertJsonPath('activities.success', 1)
            ->assertJsonPath('activities.failed', 1)
            ->assertJsonPath('activities.success_rate', 0.5)
            ->assertJsonPath('workout.total', 1)
            ->assertJsonPath('workout.completed', 1)
            // Hanya set yang selesai dihitung: 60 x 10.
            ->assertJsonPath('workout.total_volume', '600.00')
            ->assertJsonPath('finance.income', '500000.00')
            ->assertJsonPath('finance.expense', '75000.00')
            ->assertJsonPath('finance.net', '425000.00')
            ->assertJsonPath('finance.expense_by_category.0.category', 'Makan')
            ->assertJsonPath('finance.expense_by_category.0.total', '75000.00');
    }

    public function test_analytics_is_empty_and_zero_safe_without_data(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/analytics')
            ->assertOk()
            ->assertJsonPath('tasks.total', 0)
            ->assertJsonPath('tasks.completion_rate', 0)
            ->assertJsonPath('activities.total', 0)
            ->assertJsonPath('activities.success_rate', 0)
            ->assertJsonPath('workout.total_volume', '0.00')
            ->assertJsonPath('finance.income', '0.00')
            ->assertJsonPath('finance.net', '0.00')
            ->assertJsonCount(0, 'finance.expense_by_category');
    }

    public function test_analytics_is_scoped_to_the_authenticated_user(): void
    {
        $owner = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $owner->tasks()->create(['title' => 'Rahasia', 'due_at' => '2026-12-16 10:00:00']);
        Sanctum::actingAs(User::factory()->create(['time_zone' => 'Asia/Jakarta']));

        $this->getJson('/api/v1/analytics?from=2026-12-01&to=2026-12-31')
            ->assertOk()->assertJsonPath('tasks.total', 0);
    }
}
