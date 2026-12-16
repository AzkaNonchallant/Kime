<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TimezoneBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function jakartaUser(): User
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_offset_timestamp_is_stored_as_utc(): void
    {
        $user = $this->jakartaUser();

        $id = $this->postJson('/api/v1/tasks', [
            'title' => 'Besok subuh',
            'due_at' => '2026-12-17T05:00:00+07:00',
        ])->assertCreated()
            ->assertJsonPath('data.due_at', '2026-12-17T05:00:00+07:00')
            ->json('data.id');

        // 05:00 WIB = 22:00 UTC hari sebelumnya.
        $this->assertDatabaseHas('tasks', [
            'id' => $id,
            'due_at' => '2026-12-16 22:00:00',
        ]);
    }

    public function test_local_date_views_respect_users_day_boundary(): void
    {
        $user = $this->jakartaUser();

        $this->postJson('/api/v1/tasks', ['title' => 'besok subuh', 'due_at' => '2026-12-17T05:00:00+07:00'])->assertCreated();
        $this->postJson('/api/v1/tasks', ['title' => 'malam ini', 'due_at' => '2026-12-16T23:30:00+07:00'])->assertCreated();
        $this->postJson('/api/v1/tasks', ['title' => 'kemarin malam', 'due_at' => '2026-12-15T23:00:00+07:00'])->assertCreated();

        $this->getJson('/api/v1/tasks?view=today')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'malam ini');

        $this->getJson('/api/v1/tasks?view=overdue')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'kemarin malam');

        $this->getJson('/api/v1/tasks?view=upcoming')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'besok subuh');

        $this->getJson('/api/v1/tasks?from=2026-12-16&to=2026-12-16')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'malam ini');
    }

    public function test_calendar_places_events_on_the_local_date(): void
    {
        $this->jakartaUser();

        $this->postJson('/api/v1/tasks', ['title' => 'malam ini', 'due_at' => '2026-12-16T23:30:00+07:00'])->assertCreated();
        $this->postJson('/api/v1/tasks', ['title' => 'kemarin malam', 'due_at' => '2026-12-15T23:00:00+07:00'])->assertCreated();

        $events = $this->getJson('/api/v1/calendar/events?from=2026-12-16&to=2026-12-16&types[]=task')
            ->assertOk()
            ->json('data');

        $this->assertSame(['malam ini'], array_column($events, 'title'));
        $this->assertSame('2026-12-16', $events[0]['date']);
    }

    public function test_naive_datetime_input_is_read_in_users_zone(): void
    {
        $this->jakartaUser();

        $this->postJson('/api/v1/tasks', [
            'title' => 'Tanpa offset',
            'due_at' => '2026-12-17 05:00:00',
        ])->assertCreated()
            ->assertJsonPath('data.due_at', '2026-12-17T05:00:00+07:00');
    }

    public function test_task_due_today_is_not_overdue(): void
    {
        $user = $this->jakartaUser();

        $user->tasks()->create(['title' => 'hari ini', 'due_at' => now('Asia/Jakarta')->endOfDay()->utc()]);

        $this->getJson('/api/v1/tasks?view=overdue')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_timezone_change_moves_the_day_boundary(): void
    {
        // 16 Des 2026 18:00 UTC = 17 Des 01:00 WIB.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 18:00:00', 'UTC'));

        $user = $this->jakartaUser();
        // Tugas jatuh 17 Des 05:00 UTC = 17 Des 12:00 WIB.
        // Di Jakarta itu "hari ini", di UTC masih "besok".
        $user->tasks()->create(['title' => 'siang 17', 'due_at' => '2026-12-17 05:00:00']);

        $this->getJson('/api/v1/tasks?view=today')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'siang 17');

        $this->patchJson('/api/v1/profile', ['time_zone' => 'UTC'])->assertOk();

        $this->getJson('/api/v1/tasks?view=today')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/tasks?view=upcoming')->assertOk()->assertJsonPath('meta.total', 1);
    }
}
