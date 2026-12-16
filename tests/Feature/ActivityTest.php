<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_crud_with_weekly_schedule(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/activities', [
            'name' => 'Lari pagi',
            'description' => 'Cardio ringan',
            'schedules' => [[
                'frequency' => 'weekly',
                'start_time' => '05:30',
                'duration_minutes' => 30,
                'days_of_week' => [1, 3, 5],
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.schedules.0.days_of_week', [1, 3, 5])
            ->json('data.id');

        $this->patchJson("/api/v1/activities/{$id}", ['name' => 'Lari sore'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Lari sore');

        $this->getJson('/api/v1/activities')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->deleteJson("/api/v1/activities/{$id}")->assertNoContent();
        $this->assertSame(0, Activity::count());
    }

    public function test_no_calendar_occurrences_on_unscheduled_days(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        // 2026-12-16 = Rabu (3). Jadwal hanya Senin (1).
        $this->postJson('/api/v1/activities', [
            'name' => 'Renang',
            'schedules' => [['frequency' => 'weekly', 'days_of_week' => [1]]],
        ])->assertCreated();

        $this->getJson('/api/v1/calendar/events?from=2026-12-16&to=2026-12-16&types[]=activity')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/calendar/events?from=2026-12-21&to=2026-12-21&types[]=activity')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_daily_schedule_appears_every_day(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/activities', [
            'name' => 'Baca buku',
            'schedules' => [['frequency' => 'daily', 'start_time' => '21:00']],
        ])->assertCreated();

        $this->getJson('/api/v1/calendar/events?from=2026-12-14&to=2026-12-20&types[]=activity')
            ->assertOk()
            ->assertJsonCount(7, 'data');
    }

    public function test_evaluating_a_date_never_overwrites_other_dates(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $activity = $user->activities()->create(['name' => 'Coding']);

        $this->postJson("/api/v1/activities/{$activity->id}/logs", [
            'date' => '2026-12-15',
            'status' => 'success',
            'notes' => 'Selesai refactor',
        ])->assertCreated()->assertJsonPath('data.status', 'success');

        $this->postJson("/api/v1/activities/{$activity->id}/logs", [
            'date' => '2026-12-16',
            'status' => 'failed',
        ])->assertCreated();

        $this->assertDatabaseHas('activity_logs', ['activity_id' => $activity->id, 'date' => '2026-12-15 00:00:00', 'status' => 'success']);
        $this->assertDatabaseHas('activity_logs', ['activity_id' => $activity->id, 'date' => '2026-12-16 00:00:00', 'status' => 'failed']);
        $this->assertSame(2, $activity->logs()->count());
    }

    public function test_duplicate_log_for_same_date_is_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $activity = $user->activities()->create(['name' => 'Coding']);
        $activity->logs()->create(['date' => '2026-12-16', 'status' => 'success']);

        $this->postJson("/api/v1/activities/{$activity->id}/logs", [
            'date' => '2026-12-16',
            'status' => 'failed',
        ])->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_passing_dates_are_not_automatically_failed(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/activities', [
            'name' => 'Meditasi',
            'schedules' => [['frequency' => 'daily']],
        ])->json('data.id');

        // Tanggal masa lalu tanpa evaluasi tetap not_evaluated.
        $response = $this->getJson('/api/v1/calendar/events?from=2020-01-01&to=2020-01-03&types[]=activity')->assertOk();

        $statuses = array_column($response->json('data'), 'status');
        $this->assertSame(['not_evaluated'], array_values(array_unique($statuses)));
        $this->assertSame(0, $this->getJson("/api/v1/activities/{$id}/logs/summary")->json('totals.failed'));
    }

    public function test_log_summary_and_update(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $activity = $user->activities()->create(['name' => 'Lari']);

        $logId = $this->postJson("/api/v1/activities/{$activity->id}/logs", [
            'date' => '2026-12-16',
            'status' => 'success',
        ])->json('data.id');

        $activity->logs()->create(['date' => '2026-12-17', 'status' => 'failed', 'assessed_at' => now()]);

        $this->patchJson("/api/v1/activities/{$activity->id}/logs/{$logId}", ['status' => 'skipped'])
            ->assertOk()
            ->assertJsonPath('data.status', 'skipped');

        $this->getJson("/api/v1/activities/{$activity->id}/logs/summary")
            ->assertOk()
            ->assertJsonPath('totals.skipped', 1)
            ->assertJsonPath('totals.failed', 1);

        $this->getJson("/api/v1/activities/{$activity->id}/logs?status=failed")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_logs_are_isolated_between_users_and_activities(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $activity = $owner->activities()->create(['name' => 'Privat']);
        $other = $owner->activities()->create(['name' => 'Lain']);
        $log = $activity->logs()->create(['date' => '2026-12-16', 'status' => 'success']);
        Sanctum::actingAs($intruder);

        $this->getJson("/api/v1/activities/{$activity->id}/logs")->assertForbidden();
        $this->postJson("/api/v1/activities/{$activity->id}/logs", ['date' => '2026-12-17', 'status' => 'success'])->assertForbidden();
        $this->patchJson("/api/v1/activities/{$activity->id}/logs/{$log->id}", ['status' => 'failed'])->assertForbidden();
        $this->deleteJson("/api/v1/activities/{$activity->id}/logs/{$log->id}")->assertForbidden();

        // Log milik activity lain di bawah activity yang sama tidak boleh tersentuh.
        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/activities/{$other->id}/logs/{$log->id}", ['status' => 'failed'])->assertNotFound();

        $this->assertSame('success', $log->fresh()->status->value);
    }

    public function test_biweekly_schedule_skips_the_off_week(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        // Mulai Senin 7 Des 2026, tiap 2 minggu.
        $this->postJson('/api/v1/activities', [
            'name' => 'Lari 2 mingguan',
            'start_date' => '2026-12-07',
            'schedules' => [[
                'frequency' => 'weekly',
                'repeat_interval' => 2,
                'days_of_week' => [1],
            ]],
        ])->assertCreated();

        $appears = fn (string $date) => count(
            $this->getJson("/api/v1/calendar/events?from={$date}&to={$date}&types[]=activity")->json('data')
        );

        $this->assertSame(1, $appears('2026-12-07'));
        $this->assertSame(0, $appears('2026-12-14'));
        $this->assertSame(1, $appears('2026-12-21'));
        $this->assertSame(0, $appears('2026-12-28'));
    }

    public function test_schedule_starts_on_the_start_date_even_in_another_timezone(): void
    {
        $user = User::factory()->create(['time_zone' => 'America/New_York']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/activities', [
            'name' => 'Baca',
            'start_date' => '2026-12-16',
            'finish_date' => '2026-12-16',
            'schedules' => [['frequency' => 'daily']],
        ])->assertCreated();

        $this->getJson('/api/v1/calendar/events?from=2026-12-16&to=2026-12-16&types[]=activity')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/calendar/events?from=2026-12-17&to=2026-12-17&types[]=activity')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
