<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\Clock;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Analytics ringan (brief Phase 6) — dihitung langsung dari tabel sumber,
 * tanpa tabel agregat tambahan.
 */
class AnalyticsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $user = $request->user();
        $zone = Clock::zone($user->time_zone);

        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'], $zone)->endOfDay() : CarbonImmutable::now($zone)->endOfDay();
        $from = isset($data['from'])
            ? CarbonImmutable::parse($data['from'], $zone)->startOfDay()
            : $to->subDays(29)->startOfDay();

        $start = Clock::dayRange($from->toDateString(), $zone)[0];
        $end = Clock::dayRange($to->toDateString(), $zone)[1];
        $startDate = $from->toDateString();
        $endDate = $to->toDateString();

        $tasks = $user->tasks()->whereBetween('due_at', [$start, $end]);
        $taskTotal = (clone $tasks)->count();
        $taskCompleted = (clone $tasks)->whereNotNull('completed_at')->count();

        $logCounts = ActivityLog::query()
            ->whereIn('activity_id', $user->activities()->select('id'))
            ->whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $activityTotal = (int) $logCounts->sum();
        $activitySuccess = (int) ($logCounts['success'] ?? 0);

        $sessions = $user->trainingSessions()
            ->whereDate('scheduled_date', '>=', $startDate)
            ->whereDate('scheduled_date', '<=', $endDate);
        $sessionTotal = (clone $sessions)->count();
        $sessionCompleted = (clone $sessions)->where('status', 'completed')->count();
        $totalVolume = $user->trainingSessions()
            ->whereDate('scheduled_date', '>=', $startDate)->whereDate('scheduled_date', '<=', $endDate)
            ->with(['movements.sets'])
            ->get()
            ->flatMap(fn ($session) => $session->movements->flatMap->sets)
            ->filter(fn ($set) => $set->completed && $set->weight !== null && $set->reps !== null)
            ->reduce(fn (string $carry, $set) => Money::add($carry, bcmul((string) $set->weight, (string) $set->reps, 2)), '0.00');

        $finance = $user->transactions()
            ->confirmed()
            ->whereBetween('transaction_at', [$start, $end])
            ->selectRaw('transaction_type, sum(amount) as total')
            ->groupBy('transaction_type')
            ->pluck('total', 'transaction_type');

        $expenseByCategory = $user->transactions()
            ->confirmed()
            ->where('transactions.transaction_type', 'expense')
            ->whereBetween('transactions.transaction_at', [$start, $end])
            ->leftJoin('finance_categories', 'finance_categories.id', '=', 'transactions.finance_category_id')
            ->selectRaw('transactions.finance_category_id as category_id')
            ->selectRaw('finance_categories.name as category_name')
            ->selectRaw('sum(transactions.amount) as total')
            ->groupBy('transactions.finance_category_id', 'finance_categories.name')
            ->get()
            ->map(fn ($row) => [
                'category_id' => $row->category_id,
                'category' => $row->category_name ?? 'Tanpa kategori',
                'total' => Money::format((string) $row->total),
            ])
            // Urut dari nominal terbesar memakai bccomp, bukan float.
            ->sort(fn (array $a, array $b) => bccomp($b['total'], $a['total'], 2))
            ->values()
            ->all();

        return response()->json([
            'from' => $startDate,
            'to' => $endDate,
            'timezone' => $zone,
            'tasks' => [
                'total' => $taskTotal,
                'completed' => $taskCompleted,
                'completion_rate' => $this->rate($taskCompleted, $taskTotal),
            ],
            'activities' => [
                'total' => $activityTotal,
                'success' => $activitySuccess,
                'failed' => (int) ($logCounts['failed'] ?? 0),
                'not_evaluated' => (int) ($logCounts['not_evaluated'] ?? 0),
                'skipped' => (int) ($logCounts['skipped'] ?? 0),
                'success_rate' => $this->rate($activitySuccess, $activityTotal),
            ],
            'workout' => [
                'total' => $sessionTotal,
                'completed' => $sessionCompleted,
                'completion_rate' => $this->rate($sessionCompleted, $sessionTotal),
                'total_volume' => Money::format($totalVolume),
            ],
            'finance' => [
                'income' => Money::format((string) ($finance['income'] ?? 0)),
                'expense' => Money::format((string) ($finance['expense'] ?? 0)),
                'net' => Money::sub((string) ($finance['income'] ?? 0), (string) ($finance['expense'] ?? 0)),
                'currency' => $user->wallets()->value('currency') ?? 'IDR',
                'expense_by_category' => $expenseByCategory,
            ],
        ]);
    }

    /**
     * Rasio 0–1 dengan dua desimal; nol bila tidak ada data.
     */
    private function rate(int $part, int $total): float
    {
        return $total === 0 ? 0.0 : round($part / $total, 2);
    }
}
