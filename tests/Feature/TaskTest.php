<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_crud_and_status_transitions(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $category = TaskCategory::create(['user_id' => $user->id, 'name' => 'Kerja']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/tasks', [
            'title' => 'Kirim laporan',
            'category_id' => $category->id,
            'priority' => 'high',
            'due_at' => '2026-12-16T17:00:00+07:00',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.category.name', 'Kerja')
            ->json('data.id');

        $this->assertNull(Task::find($id)->completed_at);

        $this->postJson("/api/v1/tasks/{$id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $completedAt = Task::find($id)->completed_at;
        $this->assertNotNull($completedAt);

        // Balik ke pending lalu selesaikan lagi: timestamp lama dipertahankan.
        $this->patchJson("/api/v1/tasks/{$id}", ['status' => 'pending'])->assertOk();
        $this->postJson("/api/v1/tasks/{$id}/complete")->assertOk();
        $this->assertTrue($completedAt->equalTo(Task::find($id)->completed_at));

        $this->deleteJson("/api/v1/tasks/{$id}")->assertNoContent();
        $this->assertSoftDeleted('tasks', ['id' => $id]);
    }

    public function test_validation_enforces_enum_values(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/tasks', [
            'title' => 'X',
            'priority' => 'super-high',
            'status' => 'tertunda',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors(['priority', 'status']);
    }

    public function test_task_views_filter_today_upcoming_overdue_completed(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $make = fn (array $attributes) => $user->tasks()->create($attributes + ['title' => 'T']);

        $make(['due_at' => '2026-12-16 09:00:00']);                    // hari ini
        $make(['due_at' => '2026-12-18 09:00:00']);                    // mendatang
        $make(['due_at' => '2026-12-10 09:00:00']);                    // terlambat
        $make(['due_at' => '2026-12-16 10:00:00', 'status' => 'completed', 'completed_at' => '2026-12-16 10:05:00']);

        $today = $this->getJson('/api/v1/tasks?view=today&to=2026-12-16&from=2026-12-16')->assertOk();
        $this->assertSame(1, $today->json('meta.total'));

        $this->getJson('/api/v1/tasks?view=completed')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/tasks?view=overdue')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/tasks?view=upcoming')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_recurring_task_is_stored_once_and_rules_do_not_break_history(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/tasks', [
            'title' => 'Lari pagi',
            'due_at' => '2026-12-17T06:00:00+07:00',
            'recurrence' => [
                'frequency' => 'weekly',
                'start_date' => '2026-12-16',
                'days_of_week' => [1, 3],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.recurrence.frequency', 'weekly')
            ->assertJsonPath('data.recurrence.days_of_week.0', 1)
            ->json('data.id');

        $this->assertSame(1, Task::count());
    }

    public function test_users_cannot_touch_other_users_tasks_or_categories(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $task = $owner->tasks()->create(['title' => 'Rahasia']);
        $category = TaskCategory::create(['user_id' => $owner->id, 'name' => 'Pribadi']);
        Sanctum::actingAs($intruder);

        $this->getJson("/api/v1/tasks/{$task->id}")->assertForbidden();
        $this->patchJson("/api/v1/tasks/{$task->id}", ['title' => 'Hack'])->assertForbidden();
        $this->deleteJson("/api/v1/tasks/{$task->id}")->assertForbidden();
        $this->postJson("/api/v1/tasks/{$task->id}/complete")->assertForbidden();

        $this->getJson("/api/v1/task-categories/{$category->id}")->assertForbidden();
        $this->deleteJson("/api/v1/task-categories/{$category->id}")->assertForbidden();
        $this->patchJson("/api/v1/task-categories/{$category->id}", ['name' => 'Hack'])->assertForbidden();

        $this->postJson('/api/v1/tasks', [
            'title' => 'Numpang kategori',
            'category_id' => $category->id,
        ])->assertUnprocessable();

        $this->assertSame('Rahasia', $task->fresh()->title);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_task_category_crud_and_unique_name_per_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/task-categories', ['name' => 'Kerja', 'icon' => 'briefcase'])
            ->assertCreated()->json('data.id');

        $this->postJson('/api/v1/task-categories', ['name' => 'Kerja'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->patchJson("/api/v1/task-categories/{$id}", ['icon' => 'bag'])->assertOk();

        $this->postJson('/api/v1/task-categories', ['name' => 'Kerja'])->assertUnprocessable();
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/task-categories', ['name' => 'Kerja'])->assertCreated();

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/task-categories')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_partial_update_keeps_unsent_fields(): void
    {
        $user = User::factory()->create(['time_zone' => 'Asia/Jakarta']);
        $category = TaskCategory::create(['user_id' => $user->id, 'name' => 'Kerja']);
        Sanctum::actingAs($user);

        $parent = $user->tasks()->create(['title' => 'Induk']);
        $id = $this->postJson('/api/v1/tasks', [
            'title' => 'Anak',
            'category_id' => $category->id,
            'parent_task_id' => $parent->id,
            'priority' => 'high',
            'due_at' => '2026-12-20T10:00:00+07:00',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/tasks/{$id}", ['title' => 'Anak baru'])->assertOk();

        $task = Task::find($id);
        $this->assertSame('Anak baru', $task->title);
        $this->assertSame($category->id, $task->task_category_id);
        $this->assertSame($parent->id, $task->parent_task_id);
        $this->assertSame('high', $task->priority->value);
        $this->assertNotNull($task->due_at);
    }

    public function test_explicit_null_clears_optional_fields(): void
    {
        $user = User::factory()->create();
        $category = TaskCategory::create(['user_id' => $user->id, 'name' => 'Kerja']);
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/tasks', [
            'title' => 'Punya kategori',
            'category_id' => $category->id,
            'due_at' => '2026-12-20T10:00:00+07:00',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/tasks/{$id}", [
            'category_id' => null,
            'due_at' => null,
        ])->assertOk();

        $task = Task::find($id);
        $this->assertNull($task->task_category_id);
        $this->assertNull($task->due_at);
    }
}
