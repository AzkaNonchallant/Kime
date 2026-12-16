<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_default_settings_are_created_on_first_request(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.todo_reminders', true)
            ->assertJsonPath('data.workout_reminders', true)
            ->assertJsonPath('data.activity_reminders', true)
            ->assertJsonPath('data.daily_summary', true)
            ->assertJsonPath('data.import_pending', true)
            ->assertJsonPath('data.push_enabled', false)
            ->assertJsonPath('data.daily_summary_time', '20:00')
            ->assertJsonPath('data.time_zone', 'Asia/Jakarta');

        $this->assertSame(1, UserSetting::count());
    }

    public function test_settings_can_be_updated_and_are_scoped_to_the_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/settings', [
            'workout_reminders' => false,
            'push_enabled' => true,
            'daily_summary_time' => '21:30',
        ])->assertOk()
            ->assertJsonPath('data.workout_reminders', false)
            ->assertJsonPath('data.push_enabled', true)
            ->assertJsonPath('data.daily_summary_time', '21:30');

        $this->assertSame('21:30:00', $user->setting()->first()->daily_summary_time);

        $this->patchJson('/api/v1/settings', ['daily_summary_time' => '25:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('daily_summary_time');

        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/settings')
            ->assertOk()->assertJsonPath('data.workout_reminders', true);
    }

    public function test_due_todo_reminder_creates_one_in_app_notification(): void
    {
        Carbon::setTestNow('2026-12-16 02:00:00'); // 09:00 WIB
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $user->tasks()->create([
            'title' => 'Kirim laporan',
            'due_at' => '2026-12-16 10:00:00',
            'reminder_at' => '2026-12-16 03:00:00', // 10:00 WIB
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kind', 'todo_reminder')
            ->assertJsonPath('data.0.body', 'Kirim laporan')
            ->assertJsonPath('data.0.read_at', null);

        // Permintaan ulang tidak menggandakan notifikasi.
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame(1, AppNotification::count());

        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()->assertJsonPath('data.unread', 1);
    }

    public function test_disabled_preferences_suppress_notifications(): void
    {
        Carbon::setTestNow('2026-12-16 03:00:00');
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $user->tasks()->create([
            'title' => 'Kirim laporan',
            'due_at' => '2026-12-16 04:00:00',
            'reminder_at' => '2026-12-16 03:00:00',
        ]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/settings', ['todo_reminders' => false])->assertOk();

        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_activity_reminder_only_for_unlogged_scheduled_activities(): void
    {
        Carbon::setTestNow('2026-12-16 02:00:00');
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $unlogged = $user->activities()->create(['name' => 'Lari pagi']);
        $schedule = $unlogged->schedules()->create(['frequency' => 'weekly', 'start_time' => '05:00:00']);
        $schedule->days()->create(['day_of_week' => 3]); // 2026-12-16 = Rabu

        $logged = $user->activities()->create(['name' => 'Meditasi']);
        $loggedSchedule = $logged->schedules()->create(['frequency' => 'weekly', 'start_time' => '06:00:00']);
        $loggedSchedule->days()->create(['day_of_week' => 3]);
        $logged->logs()->create(['date' => '2026-12-16', 'status' => 'success']);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kind', 'activity_reminder')
            ->assertJsonPath('data.0.body', 'Lari pagi');
    }

    public function test_workout_and_import_reminders(): void
    {
        Carbon::setTestNow('2026-12-16 02:00:00');
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $user->trainingSessions()->create([
            'session_name' => 'Push A',
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '18:00:00',
        ]);
        $user->transactionImports()->create([
            'source_type' => 'sms',
            'idempotency_key' => 'sms-1',
            'parsed_amount' => '25000',
            'parsed_merchant' => 'INDOMARET',
            'imported_at' => now()->subDay(),
            'status' => 'pending',
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['kind' => 'workout_reminder'])
            ->assertJsonFragment(['kind' => 'import_pending']);
    }

    public function test_daily_summary_waits_until_configured_local_time(): void
    {
        Carbon::setTestNow('2026-12-16 05:00:00'); // 12:00 WIB, sebelum 20:00
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);

        Carbon::setTestNow('2026-12-16 14:00:00'); // 21:00 WIB
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kind', 'daily_summary');
    }

    public function test_notifications_can_be_marked_read_and_deleted_by_owner_only(): void
    {
        Carbon::setTestNow('2026-12-16 03:00:00');
        $owner = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $owner->tasks()->create([
            'title' => 'Kirim laporan',
            'due_at' => '2026-12-16 04:00:00',
            'reminder_at' => '2026-12-16 03:00:00',
        ]);
        Sanctum::actingAs($owner);

        $id = $this->getJson('/api/v1/notifications')->assertOk()->json('data.0.id');

        $intruder = User::factory()->create();
        Sanctum::actingAs($intruder);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);
        $this->postJson("/api/v1/notifications/{$id}/read")->assertForbidden();
        $this->deleteJson("/api/v1/notifications/{$id}")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/notifications/{$id}/read")
            ->assertOk()
            ->assertJsonPath('data.read_at', fn ($value) => is_string($value) && str_contains($value, '+07:00'));

        $this->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.marked', 0);

        $this->deleteJson("/api/v1/notifications/{$id}")->assertNoContent();
        $this->assertSame(0, AppNotification::count());
    }
}
