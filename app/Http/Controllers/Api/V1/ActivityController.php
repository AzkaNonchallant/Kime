<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreActivityRequest;
use App\Http\Requests\UpdateActivityRequest;
use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $activities = $request->user()->activities()
            ->with('schedules.days')
            ->when(array_key_exists('active', $filters), fn ($query) => $query->where('active', (bool) $filters['active']))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20);

        return ActivityResource::collection($activities);
    }

    public function store(StoreActivityRequest $request): JsonResponse
    {
        $activity = DB::transaction(function () use ($request) {
            $activity = $request->user()->activities()->create(
                collect($request->validated())->only(['name', 'description', 'active', 'start_date', 'finish_date'])->all()
            );

            // Nilai default kolom (active) baru terbaca setelah refresh.
            $activity->refresh();

            $this->syncSchedules($activity, $request->validated()['schedules'] ?? []);

            return $activity;
        });

        return (new ActivityResource($activity->load('schedules.days')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Activity $activity): ActivityResource
    {
        $this->authorize('view', $activity);

        return new ActivityResource($activity->load('schedules.days'));
    }

    public function update(UpdateActivityRequest $request, Activity $activity): ActivityResource
    {
        $this->authorize('update', $activity);

        $activity->update($request->validated());

        return new ActivityResource($activity->refresh()->load('schedules.days'));
    }

    public function destroy(Activity $activity): JsonResponse
    {
        $this->authorize('delete', $activity);

        $activity->delete();

        return response()->json(null, 204);
    }

    private function syncSchedules(Activity $activity, array $schedules): void
    {
        foreach ($schedules as $schedule) {
            $model = $activity->schedules()->create([
                'frequency' => $schedule['frequency'],
                'repeat_interval' => $schedule['repeat_interval'] ?? 1,
                'start_time' => $schedule['start_time'] ?? null,
                'duration_minutes' => $schedule['duration_minutes'] ?? null,
                'active' => $schedule['active'] ?? true,
            ]);

            foreach (array_unique($schedule['days_of_week'] ?? []) as $day) {
                $model->days()->create(['day_of_week' => $day]);
            }
        }
    }
}
