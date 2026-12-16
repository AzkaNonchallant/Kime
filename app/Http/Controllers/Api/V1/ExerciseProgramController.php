<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExerciseProgramRequest;
use App\Http\Requests\UpdateExerciseProgramRequest;
use App\Http\Resources\ExerciseProgramResource;
use App\Models\ExerciseProgram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ExerciseProgramController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $programs = $request->user()->exercisePrograms()
            ->with('days.movements.movement')
            ->withCount('sessions')
            ->when(array_key_exists('active', $filters), fn ($query) => $query->where('active', (bool) $filters['active']))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20);

        return ExerciseProgramResource::collection($programs);
    }

    public function store(StoreExerciseProgramRequest $request): JsonResponse
    {
        $program = DB::transaction(function () use ($request) {
            $program = $request->user()->exercisePrograms()->create(
                collect($request->validated())->only(['name', 'description', 'active'])->all()
            );

            // Nilai default kolom (active) baru terbaca setelah refresh.
            $program->refresh();

            $this->syncDays($program, $request->validated()['days'] ?? []);

            return $program;
        });

        return (new ExerciseProgramResource($program->load('days.movements.movement')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(ExerciseProgram $workoutPlan): ExerciseProgramResource
    {
        $this->authorize('view', $workoutPlan);

        return new ExerciseProgramResource($workoutPlan->load('days.movements.movement')->loadCount('sessions'));
    }

    /**
     * Mengubah program tidak menyentuh sesi lama: sesi menyimpan snapshot nama
     * gerakan/sesi sendiri, bukan referensi hidup ke program.
     */
    public function update(UpdateExerciseProgramRequest $request, ExerciseProgram $workoutPlan): ExerciseProgramResource
    {
        $this->authorize('update', $workoutPlan);

        DB::transaction(function () use ($request, $workoutPlan) {
            $data = $request->validated();

            $workoutPlan->update(collect($data)->only(['name', 'description', 'active'])->all());

            if (array_key_exists('days', $data)) {
                // Hari program hanya boleh diganti bila belum ada sesi yang menunjuk hari lama.
                $workoutPlan->days()->each(function ($day) {
                    $day->movements()->delete();
                });
                $workoutPlan->days()->delete();
                $this->syncDays($workoutPlan, $data['days'] ?? []);
            }
        });

        return new ExerciseProgramResource($workoutPlan->refresh()->load('days.movements.movement')->loadCount('sessions'));
    }

    public function destroy(ExerciseProgram $workoutPlan): JsonResponse
    {
        $this->authorize('delete', $workoutPlan);

        // Program yang sudah punya sesi dinonaktifkan agar histori sesi tetap utuh.
        if ($workoutPlan->sessions()->exists()) {
            $workoutPlan->update(['active' => false]);

            return response()->json([
                'message' => 'Program sudah punya sesi latihan sehingga dinonaktifkan, bukan dihapus.',
            ]);
        }

        $workoutPlan->delete();

        return response()->json(null, 204);
    }

    private function syncDays(ExerciseProgram $program, array $days): void
    {
        collect($days)
            ->sortBy('day_of_week')
            ->values()
            ->each(function (array $day) use ($program) {
                $model = $program->days()->create([
                    'day_of_week' => $day['day_of_week'],
                    'day_name' => $day['day_name'],
                    'day_type' => $day['day_type'] ?? 'training',
                    'schedule_time' => $day['schedule_time'] ?? null,
                    'sort_order' => $day['sort_order'] ?? 0,
                ]);

                collect($day['movements'] ?? [])
                    ->values()
                    ->each(function (array $movement, int $index) use ($model) {
                        $model->movements()->create([
                            'exercise_movement_id' => $movement['exercise_movement_id'],
                            'sort_order' => $movement['sort_order'] ?? $index,
                            'target_sets' => $movement['target_sets'] ?? 3,
                            'target_reps' => $movement['target_reps'] ?? '8-12',
                            'rest_seconds' => $movement['rest_seconds'] ?? null,
                            'notes' => $movement['notes'] ?? null,
                        ]);
                    });
            });
    }
}
