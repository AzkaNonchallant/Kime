<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CalendarControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_merges_events_from_every_module(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $wallet = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank']);
        Sanctum::actingAs($user);

        $user->tasks()->create(['title' => 'Rapat', 'due_at' => '2026-12-16 09:00:00']);
        $user->trainingSessions()->create(['session_name' => 'Push A', 'scheduled_date' => '2026-12-16', 'scheduled_time' => '18:00:00']);

        $activity = $user->activities()->create(['name' => 'Lari pagi']);
        $schedule = $activity->schedules()->create(['frequency' => 'weekly', 'start_time' => '05:30:00', 'duration_minutes' => 30]);
        $schedule->days()->create(['day_of_week' => 3]);
        $activity->logs()->create(['date' => '2026-12-16', 'status' => 'success']);

        $user->transactions()->create([
            'wallet_id' => $wallet->id,
            'transaction_type' => 'expense',
            'amount' => 25000,
            'merchant' => 'Kopi Kenangan',
            'transaction_at' => '2026-12-16 08:15:00',
        ]);

        $response = $this->getJson('/api/v1/calendar/events?from=2026-12-16&to=2026-12-16')->assertOk();

        $this->assertEqualsCanonicalizing(
            ['task', 'activity', 'workout', 'transaction'],
            array_column($response->json('data'), 'type')
        );

        $response->assertJsonPath('data.0.date', '2026-12-16');
        $this->assertSame('activity-'.$activity->id.'-2026-12-16', $response->json('data.0.id'));
        $this->assertSame('success', $response->json('data.0.status'));

        $transaction = collect($response->json('data'))->firstWhere('type', 'transaction');
        $this->assertSame('25000.00', $transaction['amount']);
        $this->assertSame('IDR', $transaction['currency']);
        $this->assertSame('transaction-'.$user->transactions()->value('id'), $transaction['id']);
    }

    public function test_it_filters_by_type(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $user->tasks()->create(['title' => 'Rapat', 'due_at' => '2026-12-16 09:00:00']);

        $response = $this->getJson('/api/v1/calendar/events?from=2026-12-16&to=2026-12-16&types[]=task');

        $response->assertOk()->assertJsonCount(1, 'data');
    }
}
