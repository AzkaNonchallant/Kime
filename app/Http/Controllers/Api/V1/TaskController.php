<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'in_progress', 'completed', 'cancelled'])],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'category_id' => ['nullable', 'integer'],
            'view' => ['nullable', Rule::in(['today', 'upcoming', 'overdue', 'completed', 'all'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $zone = Clock::zone($request->user()->time_zone);
        $today = CarbonImmutable::now($zone)->toDateString();
        [$todayStart, $todayEnd] = Clock::dayRange($today, $zone);

        $tasks = $request->user()->tasks()
            ->with(['category', 'recurrence.days'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn ($query, $priority) => $query->where('priority', $priority))
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->where('task_category_id', $id))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query
                ->where('due_at', '>=', Clock::dayRange($from, $zone)[0]))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query
                ->where('due_at', '<=', Clock::dayRange($to, $zone)[1]))
            ->when(($filters['view'] ?? null) === 'today', fn ($query) => $query
                ->open()->whereBetween('due_at', [$todayStart, $todayEnd]))
            ->when(($filters['view'] ?? null) === 'upcoming', fn ($query) => $query
                ->open()->where('due_at', '>', $todayEnd))
            ->when(($filters['view'] ?? null) === 'overdue', fn ($query) => $query->overdue($todayStart))
            ->when(($filters['view'] ?? null) === 'completed', fn ($query) => $query->where('status', 'completed'))
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return TaskResource::collection($tasks);
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = DB::transaction(function () use ($request) {
            $task = $request->user()->tasks()->create(
                $this->columns($request->validated(), $request->user()->time_zone)
            );
            $this->syncRecurrence($task, $request->validated());
            $this->syncCompletion($task);

            // Nilai default kolom (status, priority, sort_order) baru terbaca setelah refresh.
            return $task->refresh();
        });

        return $this->respond($task->load(['category', 'recurrence.days']), 201);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        $this->authorize('view', $task);

        return $this->respond($task->load(['category', 'recurrence.days', 'children']));
    }

    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        DB::transaction(function () use ($request, $task) {
            $task->fill($this->columns($request->validated(), $request->user()->time_zone))->save();
            $this->syncCompletion($task);
        });

        return $this->respond($task->refresh()->load(['category', 'recurrence.days']));
    }

    public function destroy(Task $task): JsonResponse
    {
        $this->authorize('delete', $task);

        $task->delete();

        return response()->json(null, 204);
    }

    /**
     * completed_at hanya diisi saat pertama kali selesai, dan dipertahankan sebagai histori.
     */
    public function complete(Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        $task->markCompleted();

        return $this->respond($task->refresh()->load(['category', 'recurrence.days']));
    }

    /**
     * Petakan input API ke kolom database.
     *
     * Hanya kolom yang benar-benar dikirim yang diisi, supaya PATCH parsial
     * tidak menghapus kategori, parent, atau field lain yang tidak disebut.
     */
    private function columns(array $data, ?string $timeZone = null): array
    {
        $zone = Clock::zone($timeZone);

        $columns = collect($data)->only([
            'title', 'description', 'priority', 'status', 'sort_order',
        ])->all();

        foreach (['category_id' => 'task_category_id', 'parent_task_id' => 'parent_task_id'] as $input => $column) {
            if (array_key_exists($input, $data)) {
                $columns[$column] = $data[$input];
            }
        }

        // Disimpan UTC; input tanpa offset ditafsirkan sebagai waktu lokal pengguna.
        foreach (['starts_at', 'due_at', 'reminder_at'] as $column) {
            if (array_key_exists($column, $data)) {
                $columns[$column] = Clock::toStorage($data[$column], $zone);
            }
        }

        return $columns;
    }

    private function syncCompletion(Task $task): void
    {
        if ($task->status === TaskStatus::Completed && $task->completed_at === null) {
            $task->forceFill(['completed_at' => now()])->save();
        }
    }

    private function syncRecurrence(Task $task, array $data): void
    {
        if (empty($data['recurrence'])) {
            return;
        }

        $recurrence = $task->recurrence()->create([
            'frequency' => $data['recurrence']['frequency'],
            'repeat_interval' => $data['recurrence']['repeat_interval'] ?? 1,
            'start_date' => $data['recurrence']['start_date'],
            'end_date' => $data['recurrence']['end_date'] ?? null,
        ]);

        foreach (array_unique($data['recurrence']['days_of_week'] ?? []) as $day) {
            $recurrence->days()->create(['day_of_week' => $day]);
        }
    }

    private function respond(Task $task, int $status = 200): JsonResponse
    {
        return (new TaskResource($task))->response()->setStatusCode($status);
    }
}
