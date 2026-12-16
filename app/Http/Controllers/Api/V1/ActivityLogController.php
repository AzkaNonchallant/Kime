<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActivityLogStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreActivityLogRequest;
use App\Http\Requests\UpdateActivityLogRequest;
use App\Http\Resources\ActivityLogResource;
use App\Models\Activity;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ActivityLogController extends Controller
{
    public function index(Request $request, Activity $activity): AnonymousResourceCollection
    {
        $this->authorize('view', $activity);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'string'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $logs = $activity->logs()
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('date', '<=', $to))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('date')
            ->paginate($filters['per_page'] ?? 31);

        return ActivityLogResource::collection($logs);
    }

    /**
     * Evaluasi satu tanggal. Tanggal lain tidak tersentuh, dan tanggal lewat tidak otomatis gagal.
     */
    public function store(StoreActivityLogRequest $request, Activity $activity): JsonResponse
    {
        $this->authorize('update', $activity);

        $log = $activity->logs()->create([
            'date' => $request->date('date')->toDateString(),
            'status' => $request->string('status')->toString(),
            'notes' => $request->input('notes'),
            'assessed_at' => now(),
        ]);

        return (new ActivityLogResource($log))->response()->setStatusCode(201);
    }

    public function update(UpdateActivityLogRequest $request, Activity $activity, ActivityLog $log): ActivityLogResource
    {
        $this->authorize('update', $activity);
        abort_unless($log->activity_id === $activity->id, 404);

        $data = $request->validated();

        $log->fill([
            'date' => isset($data['date']) ? $request->date('date')->toDateString() : $log->date,
            'status' => $data['status'] ?? $log->status,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $log->notes,
            'assessed_at' => now(),
        ])->save();

        return new ActivityLogResource($log->refresh());
    }

    public function destroy(Activity $activity, ActivityLog $log): JsonResponse
    {
        $this->authorize('update', $activity);
        abort_unless($log->activity_id === $activity->id, 404);

        $log->delete();

        return response()->json(null, 204);
    }

    /**
     * Riwayat agregat: status per tanggal dalam rentang, termasuk tanggal yang belum dievaluasi.
     */
    public function summary(Request $request, Activity $activity): JsonResponse
    {
        $this->authorize('view', $activity);

        $counts = $activity->logs()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'activity_id' => $activity->id,
            'totals' => [
                'success' => (int) ($counts[ActivityLogStatus::Success->value] ?? 0),
                'failed' => (int) ($counts[ActivityLogStatus::Failed->value] ?? 0),
                'not_evaluated' => (int) ($counts[ActivityLogStatus::NotEvaluated->value] ?? 0),
                'skipped' => (int) ($counts[ActivityLogStatus::Skipped->value] ?? 0),
            ],
        ]);
    }
}
