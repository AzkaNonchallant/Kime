<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActivityLogStatus;
use App\Enums\TrainingSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\TrainingSession;
use App\Support\Clock;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        $zone = Clock::zone($user->time_zone);

        $day = CarbonImmutable::parse($data['date'] ?? 'now', $zone)->startOfDay();
        [$from, $to] = Clock::dayRange($day->toDateString(), $zone);

        $activities = $user->activities()
            ->where('active', true)
            ->with([
                'schedules.days',
                'logs' => fn ($query) => $query->whereDate('date', $day->toDateString()),
            ])
            ->get()
            ->filter(fn ($activity) => $activity->isScheduledOn($day))
            ->values();

        $logs = $activities
            ->flatMap(fn ($activity) => $activity->logs)
            ->keyBy('activity_id');

        $tasks = $user->tasks()
            ->where(fn ($query) => $query
                ->whereBetween('starts_at', [$from, $to])
                ->orWhereBetween('due_at', [$from, $to]))
            ->get();

        $sessions = $user->trainingSessions()
            ->whereDate('scheduled_date', $day->toDateString())
            ->get();

        $next = $user->trainingSessions()
            ->whereDate('scheduled_date', '>=', $day->toDateString())
            ->where('status', '!=', 'completed')
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->first();

        return response()->json([
            'date' => $day->toDateString(),
            'timezone' => $zone,
            'tasks' => [
                'total' => $tasks->count(),
                'completed' => $tasks->whereNotNull('completed_at')->count(),
                'pending' => $tasks->whereNull('completed_at')->count(),
            ],
            'activities' => [
                'total' => $activities->count(),
                'successful' => $logs->where('status', ActivityLogStatus::Success)->count(),
                'failed' => $logs->where('status', ActivityLogStatus::Failed)->count(),
                'not_evaluated' => $this->notEvaluated($activities, $logs),
            ],
            'workout' => [
                'scheduled' => $sessions->count(),
                'completed' => $sessions->where('status', TrainingSessionStatus::Completed)->count(),
                'next_session' => $next ? $this->session($next, $zone) : null,
            ],
            'finance' => $this->finance($request, $from, $to),
        ]);
    }

    private function notEvaluated($activities, $logs): int
    {
        return $activities->filter(function ($activity) use ($logs) {
            return ! in_array($logs->get($activity->id)?->status?->value, ['success', 'failed'], true);
        })->count();
    }

    private function finance(Request $request, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $user = $request->user();

        $today = $user->transactions()
            ->whereBetween('transaction_at', [$from, $to])
            ->where('status', 'confirmed');

        return [
            'total_balance' => $this->money($user->wallets()->sum('current_balance')),
            'income_today' => $this->money((clone $today)->where('transaction_type', 'income')->sum('amount')),
            'expense_today' => $this->money((clone $today)->where('transaction_type', 'expense')->sum('amount')),
            'currency' => $user->wallets()->value('currency') ?? 'IDR',
        ];
    }

    private function session(TrainingSession $session, string $zone): array
    {
        return [
            'id' => $session->id,
            'session_name' => $session->session_name,
            'scheduled_date' => $session->scheduled_date->toDateString(),
            'scheduled_time' => $session->scheduled_time,
            'status' => $session->status?->value,
            'started_at' => $session->started_at?->setTimezone($zone)->toIso8601String(),
            'completed_at' => $session->completed_at?->setTimezone($zone)->toIso8601String(),
            'duration_seconds' => $session->duration_seconds,
        ];
    }

    private function money(mixed $value): string
    {
        return Money::format((string) ($value ?? '0'));
    }
}
