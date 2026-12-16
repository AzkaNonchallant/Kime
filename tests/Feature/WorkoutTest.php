<?php

namespace Tests\Feature;

use App\Models\ExerciseMovement;
use App\Models\ExerciseProgram;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_exercise_library_lists_global_and_own_movements(): void
    {
        ExerciseMovement::create(['user_id' => null, 'name' => 'Bench Press', 'body_part' => 'Chest']);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/exercises', [
            'name' => 'Pull Up',
            'body_part' => 'Back',
        ])->assertCreated()->assertJsonPath('data.is_global', false);

        $this->getJson('/api/v1/exercises')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Gerakan bawaan hanya bisa dilihat, tidak diubah.
        $global = ExerciseMovement::whereNull('user_id')->first();
        $this->getJson("/api/v1/exercises/{$global->id}")->assertOk();
        $this->patchJson("/api/v1/exercises/{$global->id}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/v1/exercises/{$global->id}")->assertForbidden();
    }

    public function test_used_movement_is_deactivated_not_deleted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $movementId = $this->postJson('/api/v1/exercises', ['name' => 'Squat'])
            ->assertCreated()->json('data.id');

        $this->postJson('/api/v1/workout-plans', [
            'name' => 'Push Pull Legs',
            'days' => [[
                'day_of_week' => 1,
                'day_name' => 'Leg Day',
                'movements' => [['exercise_movement_id' => $movementId, 'target_sets' => 4, 'target_reps' => '5']],
            ]],
        ])->assertCreated();

        $this->deleteJson("/api/v1/exercises/{$movementId}")
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertNotNull(ExerciseMovement::find($movementId));
        $this->assertFalse(ExerciseMovement::find($movementId)->active);
    }

    public function test_program_with_days_and_movements(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $bench = $user->exerciseMovements()->create(['name' => 'Bench Press']);
        $fly = $user->exerciseMovements()->create(['name' => 'Cable Fly']);

        $id = $this->postJson('/api/v1/workout-plans', [
            'name' => 'Upper Body',
            'description' => 'Dada dan punggung',
            'days' => [
                [
                    'day_of_week' => 1,
                    'day_name' => 'Push',
                    'schedule_time' => '18:00',
                    'movements' => [
                        ['exercise_movement_id' => $bench->id, 'target_sets' => 4, 'target_reps' => '8-10', 'rest_seconds' => 90],
                        ['exercise_movement_id' => $fly->id, 'target_reps' => '12'],
                    ],
                ],
                ['day_of_week' => 3, 'day_name' => 'Istirahat', 'day_type' => 'rest'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.days.0.day_name', 'Push')
            ->assertJsonPath('data.days.0.movements.0.name', 'Bench Press')
            ->assertJsonPath('data.days.0.movements.0.target_sets', 4)
            ->assertJsonPath('data.days.1.day_type', 'rest')
            ->json('data.id');

        $this->getJson("/api/v1/workout-plans/{$id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.days');
    }

    public function test_foreign_and_unknown_movements_are_rejected(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $foreign = $other->exerciseMovements()->create(['name' => 'Rahasia']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workout-plans', [
            'name' => 'Program',
            'days' => [[
                'day_of_week' => 2,
                'day_name' => 'Hari',
                'movements' => [['exercise_movement_id' => $foreign->id]],
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('days.0.movements.0.exercise_movement_id');
    }

    public function test_session_snapshots_movement_names_so_history_survives_program_edits(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $movement = $user->exerciseMovements()->create(['name' => 'Bench Press']);

        $programId = $this->postJson('/api/v1/workout-plans', [
            'name' => 'Push',
            'days' => [[
                'day_of_week' => 1,
                'day_name' => 'Push Day',
                'movements' => [['exercise_movement_id' => $movement->id]],
            ]],
        ])->assertCreated()->json('data.id');

        $dayId = ExerciseProgram::find($programId)->days()->first()->id;

        $sessionId = $this->postJson('/api/v1/workout-sessions', [
            'exercise_program_day_id' => $dayId,
            'scheduled_date' => '2026-12-16',
        ])->assertCreated()
            ->assertJsonPath('data.session_name', 'Push Day')
            ->assertJsonPath('data.movements.0.movement_name', 'Bench Press')
            ->json('data.id');

        // Master gerakan diubah dan hari program diganti: sesi lama tidak berubah.
        $movement->update(['name' => 'Barbell Bench Press']);
        $this->patchJson("/api/v1/workout-plans/{$programId}", [
            'days' => [['day_of_week' => 5, 'day_name' => 'Pull Day']],
        ])->assertOk();

        $session = TrainingSession::with('movements')->find($sessionId);
        $this->assertSame('Push Day', $session->session_name);
        $this->assertSame('Bench Press', $session->movements->first()->movement_name);
    }

    public function test_custom_session_records_sets_and_accepts_extra_movements(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/workout-sessions', [
            'session_name' => 'Latihan Bebas',
            'scheduled_date' => '2026-12-16',
            'scheduled_time' => '07:00',
            'movements' => [[
                'movement_name' => 'Push Up',
                'sets' => [
                    ['set_number' => 1, 'reps' => 15, 'completed' => true],
                    ['set_number' => 2, 'reps' => 12, 'weight' => '10.50', 'completed' => false],
                ],
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->json('data.id');

        $this->patchJson("/api/v1/workout-sessions/{$id}", [
            'status' => 'completed',
            'movements' => [[
                'movement_name' => 'Push Up',
                'sets' => [['set_number' => 1, 'reps' => 20, 'completed' => true]],
            ]],
        ])->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.movements.0.sets.0.reps', 20)
            ->assertJsonPath('data.movements.0.sets.0.weight', null);

        $session = TrainingSession::find($id);
        $this->assertNotNull($session->completed_at);
        $this->assertSame(1, $session->movements()->count());
    }

    public function test_scheduled_session_is_not_auto_completed(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $user->trainingSessions()->create([
            'session_name' => 'Lama',
            'scheduled_date' => '2020-01-01',
        ]);

        $session = TrainingSession::first();
        $this->assertSame('scheduled', $session->status->value);
        $this->assertNull($session->completed_at);
    }

    public function test_rest_day_is_stored_and_shown_in_calendar(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workout-sessions', [
            'session_name' => 'Rest Day',
            'scheduled_date' => '2026-12-18',
            'status' => 'rest_day',
        ])->assertCreated()->assertJsonPath('data.status', 'rest_day');

        $this->getJson('/api/v1/calendar/events?from=2026-12-18&to=2026-12-18&types[]=workout')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'rest_day');
    }

    public function test_users_cannot_touch_other_users_workout_data(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $program = $owner->exercisePrograms()->create(['name' => 'Privat']);
        $session = $owner->trainingSessions()->create([
            'session_name' => 'Privat',
            'scheduled_date' => '2026-12-16',
        ]);
        Sanctum::actingAs($intruder);

        $this->getJson('/api/v1/workout-plans')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/workout-sessions')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/workout-plans/{$program->id}")->assertForbidden();
        $this->getJson("/api/v1/workout-sessions/{$session->id}")->assertForbidden();
        $this->patchJson("/api/v1/workout-sessions/{$session->id}", ['status' => 'completed'])->assertForbidden();
        $this->deleteJson("/api/v1/workout-plans/{$program->id}")->assertForbidden();

        // Hari program milik pengguna lain tidak bisa dipakai.
        $day = $program->days()->create(['day_of_week' => 1, 'day_name' => 'Push']);
        $this->postJson('/api/v1/workout-sessions', [
            'exercise_program_day_id' => $day->id,
            'scheduled_date' => '2026-12-16',
        ])->assertUnprocessable()->assertJsonValidationErrors('exercise_program_day_id');
    }

    public function test_completed_session_is_marked_skipped_instead_of_deleted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/workout-sessions', [
            'session_name' => 'Selesai',
            'scheduled_date' => '2026-12-16',
            'status' => 'scheduled',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/workout-sessions/{$id}", ['status' => 'completed'])->assertOk();

        $this->deleteJson("/api/v1/workout-sessions/{$id}")
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertNotNull(TrainingSession::find($id));
        $this->assertSame('skipped', TrainingSession::find($id)->status->value);
    }
}
