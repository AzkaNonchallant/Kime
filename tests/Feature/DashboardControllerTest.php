<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_summarises_the_day(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'current_balance' => 150000]);
        Sanctum::actingAs($user);

        $user->tasks()->create(['title' => 'Rapikan meja', 'due_at' => '2026-12-16 09:00:00']);
        $user->tasks()->create(['title' => 'Laporan', 'due_at' => '2026-12-16 10:00:00', 'completed_at' => '2026-12-16 10:30:00']);

        $activity = $user->activities()->create(['name' => 'Lari pagi']);
        $schedule = $activity->schedules()->create(['frequency' => 'weekly', 'start_time' => '05:00:00']);
        $schedule->days()->create(['day_of_week' => 3]); // 2026-12-16 = Rabu
        $activity->logs()->create(['date' => '2026-12-16', 'status' => 'success']);

        $unscheduled = $user->activities()->create(['name' => 'Renang']);
        $unscheduled->schedules()->create(['frequency' => 'weekly'])->days()->create(['day_of_week' => 5]);

        $user->trainingSessions()->create(['session_name' => 'Push A', 'scheduled_date' => '2026-12-16', 'status' => 'scheduled']);
        $user->trainingSessions()->create(['session_name' => 'Pull A', 'scheduled_date' => '2026-12-18']);

        $wallet = $user->wallets()->first();
        $user->transactions()->create([
            'wallet_id' => $wallet->id,
            'transaction_type' => 'income',
            'amount' => 100000,
            'transaction_at' => '2026-12-16 08:00:00',
        ]);
        $user->transactions()->create([
            'wallet_id' => $wallet->id,
            'transaction_type' => 'expense',
            'amount' => 25000,
            'transaction_at' => '2026-12-16 12:00:00',
        ]);

        $this->getJson('/api/v1/dashboard?date=2026-12-16')
            ->assertOk()
            ->assertJsonPath('date', '2026-12-16')
            ->assertJsonPath('timezone', 'Asia/Jakarta')
            ->assertJsonPath('tasks.total', 2)
            ->assertJsonPath('tasks.completed', 1)
            ->assertJsonPath('tasks.pending', 1)
            ->assertJsonPath('activities.total', 1)
            ->assertJsonPath('activities.successful', 1)
            ->assertJsonPath('activities.not_evaluated', 0)
            ->assertJsonPath('workout.scheduled', 1)
            ->assertJsonPath('workout.completed', 0)
            ->assertJsonPath('workout.next_session.session_name', 'Push A')
            ->assertJsonPath('finance.total_balance', '150000.00')
            ->assertJsonPath('finance.income_today', '100000.00')
            ->assertJsonPath('finance.expense_today', '25000.00')
            ->assertJsonPath('finance.currency', 'IDR');
    }
}
