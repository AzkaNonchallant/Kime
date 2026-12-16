<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TrainingSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTrainingSessionRequest;
use App\Http\Requests\UpdateTrainingSessionRequest;
use App\Http\Resources\TrainingSessionResource;
use App\Models\ExerciseProgramDay;
use App\Models\TrainingSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TrainingSessionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TrainingSessionStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $sessions = $request->user()->trainingSessions()
            ->with('movements.sets')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('scheduled_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('scheduled_date', '<=', $to))
            ->orderByDesc('scheduled_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return TrainingSessionResource::collection($sessions);
    }

    /**
     * Sesi aktual boleh mengikuti hari program, atau dibuat custom pada tanggal apa pun.
     * Nama sesi dan nama gerakan disalin sebagai snapshot ke sesi.
     */
    public function store(StoreTrainingSessionRequest $request): JsonResponse
    {
        $session = DB::transaction(function () use ($request) {
            $data = $request->validated();
            $day = isset($data['exercise_program_day_id'])
                ? ExerciseProgramDay::with('movements.movement')->find($data['exercise_program_day_id'])
                : null;

            $session = $request->user()->trainingSessions()->create([
                'exercise_program_day_id' => $day?->id,
                'session_name' => $data['session_name'] ?? $day?->day_name ?? 'Latihan',
                'scheduled_date' => $data['scheduled_date'],
                'scheduled_time' => $data['scheduled_time'] ?? $day?->schedule_time,
                'status' => $data['status'] ?? TrainingSessionStatus::Scheduled->value,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($day) {
                foreach ($day->movements as $index => $movement) {
                    $session->movements()->create([
                        'exercise_movement_id' => $movement->exercise_movement_id,
                        // Snapshot nama: perubahan master tidak mengubah histori.
                        'movement_name' => $movement->movement?->name ?? 'Gerakan',
                        'sort_order' => $movement->sort_order ?? $index,
                        'notes' => $movement->notes,
                    ]);
                }
            }

            // Sesi custom boleh langsung membawa gerakan dan set aktual.
            if (array_key_exists('movements', $data) && $data['movements']) {
                $this->syncMovements($session, $data['movements']);
            }

            return $session->refresh();
        });

        return (new TrainingSessionResource($session->load('movements.sets')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(TrainingSession $workoutSession): TrainingSessionResource
    {
        $this->authorize('view', $workoutSession);

        return new TrainingSessionResource($workoutSession->load('movements.sets'));
    }

    /**
     * Mengubah sesi tidak pernah menyentuh program latihan.
     * Status selesai hanya dari keputusan pengguna, bukan karena tanggal lewat.
     */
    public function update(UpdateTrainingSessionRequest $request, TrainingSession $workoutSession): TrainingSessionResource
    {
        $this->authorize('update', $workoutSession);

        DB::transaction(function () use ($request, $workoutSession) {
            $data = $request->validated();

            $workoutSession->fill(collect($data)->only([
                'session_name', 'scheduled_date', 'scheduled_time', 'status', 'notes',
            ])->all());

            if (($data['status'] ?? null) === TrainingSessionStatus::Completed->value) {
                $workoutSession->completed_at ??= now();
                $workoutSession->started_at ??= $workoutSession->started_at ?? now();
            }

            if (($data['status'] ?? null) === TrainingSessionStatus::Scheduled->value) {
                $workoutSession->started_at = null;
                $workoutSession->completed_at = null;
            }

            $workoutSession->save();

            if (array_key_exists('movements', $data)) {
                $this->syncMovements($workoutSession, $data['movements'] ?? []);
            }
        });

        return new TrainingSessionResource($workoutSession->refresh()->load('movements.sets'));
    }

    public function destroy(TrainingSession $workoutSession): JsonResponse
    {
        $this->authorize('delete', $workoutSession);

        if ($workoutSession->status === TrainingSessionStatus::Completed) {
            // Sesi selesai adalah histori; tandai dibatalkan lewat status, bukan dihapus diam-diam.
            $workoutSession->update(['status' => TrainingSessionStatus::Skipped]);

            return response()->json([
                'message' => 'Sesi yang sudah selesai ditandai skipped, bukan dihapus.',
            ]);
        }

        $workoutSession->delete();

        return response()->json(null, 204);
    }

    /**
     * Gerakan sesi aktual bersifat bebas: pengguna boleh mencatat gerakan
     * tambahan yang tidak ada di program.
     */
    private function syncMovements(TrainingSession $session, array $movements): void
    {
        $session->movements()->delete();

        collect($movements)->values()->each(function (array $movement, int $index) use ($session) {
            $model = $session->movements()->create([
                'exercise_movement_id' => $movement['exercise_movement_id'] ?? null,
                'movement_name' => $movement['movement_name'],
                'sort_order' => $index,
                'notes' => $movement['notes'] ?? null,
            ]);

            collect($movement['sets'] ?? [])->values()->each(function (array $set, int $setIndex) use ($model) {
                $model->sets()->create([
                    'set_number' => $set['set_number'] ?? $setIndex + 1,
                    'weight' => $set['weight'] ?? null,
                    'reps' => $set['reps'] ?? null,
                    'completed' => (bool) ($set['completed'] ?? false),
                    'completed_at' => ($set['completed'] ?? false) ? now() : null,
                    'notes' => $set['notes'] ?? null,
                ]);
            });
        });
    }
}
