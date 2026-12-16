<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ActivityLogStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\TrainingSession;
use App\Models\Transaction;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CalendarController extends Controller
{
    private const TYPES = ['task', 'activity', 'workout', 'transaction'];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'view' => ['nullable', Rule::in(['month', 'week', 'agenda'])],
            'date' => ['nullable', 'date'],
            'types' => ['nullable', 'array'],
            'types.*' => [Rule::in(self::TYPES)],
        ]);

        $user = $request->user();
        $zone = Clock::zone($user->time_zone);

        // Tampilan bulan/minggu hanya menentukan rentang awal; semua data tetap
        // diambil dari tabel sumber masing-masing modul.
        $anchor = $this->anchorDay($data, $zone);
        $view = $data['view'] ?? null;

        $startDay = isset($data['from'])
            ? CarbonImmutable::parse($data['from'], $zone)->startOfDay()
            : match ($view) {
                'month' => $anchor->startOfMonth(),
                'week' => $anchor->startOfWeek(CarbonImmutable::MONDAY),
                'agenda' => $anchor,
                default => $anchor,
            };

        $endDay = isset($data['to'])
            ? CarbonImmutable::parse($data['to'], $zone)->endOfDay()
            : match ($view) {
                'month' => $anchor->endOfMonth(),
                'week' => $anchor->startOfWeek(CarbonImmutable::MONDAY)->addDays(6)->endOfDay(),
                'agenda' => $anchor->endOfDay(),
                default => $startDay->addDays(6)->endOfDay(),
            };

        $start = $startDay->setTimezone(config('app.timezone'));
        $end = $endDay->setTimezone(config('app.timezone'));

        $types = $data['types'] ?? self::TYPES;

        $events = array_merge(
            in_array('task', $types, true) ? $this->tasks($user, $startDay, $endDay, $start, $end, $zone) : [],
            in_array('activity', $types, true) ? $this->activities($user, $startDay, $endDay, $zone) : [],
            in_array('workout', $types, true) ? $this->workouts($user, $startDay, $endDay, $zone) : [],
            in_array('transaction', $types, true) ? $this->transactions($user, $start, $end, $zone) : [],
        );

        usort($events, fn (array $a, array $b) => [$a['date'], $a['type'], $a['id']] <=> [$b['date'], $b['type'], $b['id']]);

        return response()->json([
            'from' => $startDay->toDateString(),
            'to' => $endDay->toDateString(),
            'timezone' => $zone,
            'data' => $events,
        ]);
    }

    /**
     * Ringkasan harian untuk tampilan bulan/minggu: jumlah event per tanggal per jenis.
     */
    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'date' => ['nullable', 'date'],
            'types' => ['nullable', 'array'],
            'types.*' => [Rule::in(self::TYPES)],
        ]);

        $user = $request->user();
        $zone = Clock::zone($user->time_zone);
        $anchor = $this->anchorDay($data, $zone);

        $startDay = isset($data['from'])
            ? CarbonImmutable::parse($data['from'], $zone)->startOfDay()
            : $anchor->startOfMonth();
        $endDay = isset($data['to'])
            ? CarbonImmutable::parse($data['to'], $zone)->endOfDay()
            : $startDay->endOfMonth();

        $start = $startDay->setTimezone(config('app.timezone'));
        $end = $endDay->setTimezone(config('app.timezone'));
        $types = $data['types'] ?? self::TYPES;

        $events = array_merge(
            in_array('task', $types, true) ? $this->tasks($user, $startDay, $endDay, $start, $end, $zone) : [],
            in_array('activity', $types, true) ? $this->activities($user, $startDay, $endDay, $zone) : [],
            in_array('workout', $types, true) ? $this->workouts($user, $startDay, $endDay, $zone) : [],
            in_array('transaction', $types, true) ? $this->transactions($user, $start, $end, $zone) : [],
        );

        $days = [];

        for ($date = $startDay; $date->lte($endDay); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[$key] = array_fill_keys(self::TYPES, 0);
        }

        foreach ($events as $event) {
            $days[$event['date']][$event['type']] = ($days[$event['date']][$event['type']] ?? 0) + 1;
        }

        return response()->json([
            'from' => $startDay->toDateString(),
            'to' => $endDay->toDateString(),
            'timezone' => $zone,
            'data' => array_map(
                fn (string $date, array $counts) => ['date' => $date, 'counts' => $counts],
                array_keys($days),
                array_values($days),
            ),
        ]);
    }

    private function anchorDay(array $data, string $zone): CarbonImmutable
    {
        $anchor = $data['from'] ?? $data['date'] ?? $data['to'] ?? 'now';

        return CarbonImmutable::parse($anchor, $zone)->startOfDay();
    }

    private function tasks($user, CarbonImmutable $startDay, CarbonImmutable $endDay, CarbonImmutable $start, CarbonImmutable $end, string $zone): array
    {
        $events = [];

        $tasks = $user->tasks()
            ->with(['recurrence.days', 'category'])
            ->where(function ($query) use ($startDay, $endDay, $start, $end) {
                // Kejadian sekali: tanggal mulai/deadline di dalam rentang.
                // Tugas berulang: aturan aktif menyentuh rentang walau tanggal acuannya di luar.
                $query->where(fn ($q) => $q
                    ->whereBetween('starts_at', [$start, $end])
                    ->orWhereBetween('due_at', [$start, $end]))
                    ->orWhereHas('recurrence', fn ($r) => $r
                        ->whereDate('start_date', '<=', $endDay)
                        ->where(fn ($r2) => $r2->whereNull('end_date')->orWhereDate('end_date', '>=', $startDay)));
            })
            ->get();

        foreach ($tasks as $task) {
            if ($task->recurrence) {
                $recurrence = $task->recurrence;

                // Jam acuan kejadian berulang: deadline, jam mulai, atau pukul 09:00 lokal.
                $anchorTime = ($task->due_at ?? $task->starts_at)?->setTimezone($zone)->format('H:i:s') ?? '09:00:00';

                foreach ($recurrence->occurrencesBetween($startDay, $endDay) as $date) {
                    $events[] = [
                        'id' => 'task-'.$task->id.'-'.$date,
                        'type' => 'task',
                        'title' => $task->title,
                        'date' => $date,
                        'starts_at' => $this->atTime(CarbonImmutable::parse($date), $anchorTime, $zone)?->toIso8601String(),
                        'ends_at' => null,
                        'status' => $task->status?->value,
                        'amount' => null,
                        'currency' => null,
                        'source_id' => $task->id,
                        'metadata' => [
                            'priority' => $task->priority?->value,
                            'category_id' => $task->task_category_id,
                            'recurring' => true,
                        ],
                    ];
                }

                continue;
            }

            // Tugas sekali: muncul pada tanggal mulai dan/atau deadline-nya.
            $dates = array_unique(array_filter([
                $task->starts_at?->setTimezone($zone)->toDateString(),
                $task->due_at?->setTimezone($zone)->toDateString(),
            ]));

            foreach ($dates as $date) {
                if ($date < $startDay->toDateString() || $date > $endDay->toDateString()) {
                    continue;
                }

                $events[] = [
                    'id' => 'task-'.$task->id.'-'.$date,
                    'type' => 'task',
                    'title' => $task->title,
                    'date' => $date,
                    'starts_at' => $task->starts_at?->setTimezone($zone)->toIso8601String(),
                    'ends_at' => $task->due_at?->setTimezone($zone)->toIso8601String(),
                    'status' => $task->status?->value,
                    'amount' => null,
                    'currency' => null,
                    'source_id' => $task->id,
                    'metadata' => [
                        'priority' => $task->priority?->value,
                        'category_id' => $task->task_category_id,
                    ],
                ];
            }
        }

        return $events;
    }

    /**
     * Activity tidak punya tanggal tetap: kemunculannya dihitung dari jadwalnya.
     */
    private function activities($user, CarbonImmutable $startDay, CarbonImmutable $endDay, string $zone): array
    {
        $activities = $user->activities()
            ->where('active', true)
            ->with([
                'schedules.days',
                'logs' => fn ($query) => $query
                    ->whereDate('date', '>=', $startDay->toDateString())
                    ->whereDate('date', '<=', $endDay->toDateString()),
            ])
            ->get();

        $events = [];

        foreach ($activities as $activity) {
            $logs = $activity->logs->keyBy(fn (ActivityLog $log) => $log->date->toDateString());

            for ($date = $startDay; $date->lte($endDay); $date = $date->addDay()) {
                $schedule = $activity->scheduleOn($date);

                if (! $schedule) {
                    continue;
                }

                $startsAt = $this->atTime($date, $schedule->start_time, $zone);
                $log = $logs->get($date->toDateString());

                $events[] = [
                    'id' => 'activity-'.$activity->id.'-'.$date->toDateString(),
                    'type' => 'activity',
                    'title' => $activity->name,
                    'date' => $date->toDateString(),
                    'starts_at' => $startsAt?->toIso8601String(),
                    'ends_at' => $startsAt && $schedule->duration_minutes
                        ? $startsAt->addMinutes($schedule->duration_minutes)->toIso8601String()
                        : null,
                    'status' => $log?->status?->value ?? ActivityLogStatus::NotEvaluated->value,
                    'amount' => null,
                    'currency' => null,
                    'source_id' => $activity->id,
                    'metadata' => [
                        'schedule_id' => $schedule->id,
                        'log_id' => $log?->id,
                        'frequency' => $schedule->frequency,
                    ],
                ];
            }
        }

        return $events;
    }

    private function workouts($user, CarbonImmutable $startDay, CarbonImmutable $endDay, string $zone): array
    {
        return $user->trainingSessions()
            ->whereDate('scheduled_date', '>=', $startDay->toDateString())
            ->whereDate('scheduled_date', '<=', $endDay->toDateString())
            ->get()
            ->map(fn (TrainingSession $session) => [
                'id' => 'workout-'.$session->id,
                'type' => 'workout',
                'title' => $session->session_name,
                'date' => $session->scheduled_date->toDateString(),
                'starts_at' => $this->atTime($session->scheduled_date->toImmutable(), $session->scheduled_time, $zone)?->toIso8601String(),
                'ends_at' => $session->completed_at?->setTimezone($zone)->toIso8601String(),
                'status' => $session->status?->value,
                'amount' => null,
                'currency' => null,
                'source_id' => $session->id,
                'metadata' => [
                    'program_day_id' => $session->exercise_program_day_id,
                    'duration_seconds' => $session->duration_seconds,
                ],
            ])
            ->all();
    }

    private function transactions($user, CarbonImmutable $start, CarbonImmutable $end, string $zone): array
    {
        return $user->transactions()
            ->whereBetween('transaction_at', [$start, $end])
            ->get()
            ->map(fn (Transaction $transaction) => [
                'id' => 'transaction-'.$transaction->id,
                'type' => 'transaction',
                'title' => $transaction->merchant ?? ucfirst($transaction->transaction_type?->value ?? ''),
                'date' => $transaction->transaction_at->setTimezone($zone)->toDateString(),
                'starts_at' => $transaction->transaction_at->setTimezone($zone)->toIso8601String(),
                'ends_at' => null,
                'status' => $transaction->status,
                'amount' => (string) $transaction->amount,
                'currency' => $transaction->currency,
                'source_id' => $transaction->id,
                'metadata' => [
                    'transaction_type' => $transaction->transaction_type?->value,
                    'wallet_id' => $transaction->wallet_id,
                    'destination_wallet_id' => $transaction->destination_wallet_id,
                    'category_id' => $transaction->finance_category_id,
                ],
            ])
            ->all();
    }

    private function atTime(CarbonImmutable $date, mixed $time, string $zone): ?CarbonImmutable
    {
        if (! $time) {
            return null;
        }

        return $date->setTimeFromTimeString(substr((string) $time, 0, 8))->setTimezone($zone);
    }
}
