<?php

namespace App\Services;

use App\Enums\TrainingSessionStatus;
use App\Enums\TransactionImportStatus;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\UserSetting;
use App\Support\Clock;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Pembuat notifikasi in-app (brief §6.10).
 *
 * Notifikasi dihasilkan ulang dari tabel sumber saat klien meminta daftar,
 * lalu disimpan dengan `dedupe_key` agar tidak berulang. Tidak ada scheduler
 * yang berjalan di background pada MVP.
 */
class NotificationService
{
    /**
     * @return int jumlah notifikasi baru
     */
    public function sync(User $user, ?CarbonImmutable $now = null): int
    {
        $settings = $this->settings($user);
        $now ??= CarbonImmutable::now(Clock::zone($user->time_zone));
        $created = 0;

        if ($settings->todo_reminders) {
            $created += $this->todoReminders($user, $now);
        }

        if ($settings->workout_reminders) {
            $created += $this->workoutReminders($user, $now);
        }

        if ($settings->activity_reminders) {
            $created += $this->activityReminders($user, $now);
        }

        if ($settings->import_pending) {
            $created += $this->importReminders($user);
        }

        if ($settings->daily_summary) {
            $created += $this->dailySummary($user, $settings, $now);
        }

        return $created;
    }

    public function settings(User $user): UserSetting
    {
        return $user->setting()->firstOrCreate([]);
    }

    /**
     * Tugas dengan pengingat yang sudah jatuh tempo dan belum selesai.
     */
    private function todoReminders(User $user, CarbonImmutable $now): int
    {
        [$from, $to] = Clock::dayRange($now->toDateString(), $user->time_zone);

        $tasks = $user->tasks()
            ->open()
            ->whereNotNull('reminder_at')
            ->whereBetween('reminder_at', [$from, $to])
            ->get();

        return $this->store($user, $tasks->map(fn ($task) => [
            'kind' => 'todo_reminder',
            'dedupe_key' => 'todo:'.$task->id.':'.$now->toDateString(),
            'title' => 'Pengingat tugas',
            'body' => $task->title,
            'meta' => ['task_id' => $task->id, 'due_at' => $task->due_at?->toIso8601String()],
        ])->all());
    }

    /**
     * Sesi workout hari ini yang belum dimulai.
     */
    private function workoutReminders(User $user, CarbonImmutable $now): int
    {
        $sessions = $user->trainingSessions()
            ->whereDate('scheduled_date', $now->toDateString())
            ->where('status', TrainingSessionStatus::Scheduled->value)
            ->get();

        return $this->store($user, $sessions->map(fn ($session) => [
            'kind' => 'workout_reminder',
            'dedupe_key' => 'workout:'.$session->id.':'.$now->toDateString(),
            'title' => 'Jadwal latihan hari ini',
            'body' => trim($session->session_name.' '.($session->scheduled_time ? substr((string) $session->scheduled_time, 0, 5) : '')),
            'meta' => [
                'training_session_id' => $session->id,
                'scheduled_date' => $session->scheduled_date?->toDateString(),
            ],
        ])->all());
    }

    /**
     * Kegiatan yang dijadwalkan hari ini tapi belum punya catatan evaluasi.
     */
    private function activityReminders(User $user, CarbonImmutable $now): int
    {
        $activities = $user->activities()
            ->where('active', true)
            ->with(['schedules.days', 'logs' => fn ($query) => $query->whereDate('date', $now->toDateString())])
            ->get()
            ->filter(fn ($activity) => $activity->isScheduledOn($now) && $activity->logs->isEmpty());

        return $this->store($user, $activities->map(fn ($activity) => [
            'kind' => 'activity_reminder',
            'dedupe_key' => 'activity:'.$activity->id.':'.$now->toDateString(),
            'title' => 'Catat aktivitas',
            'body' => $activity->name,
            'meta' => ['activity_id' => $activity->id, 'date' => $now->toDateString()],
        ])->all());
    }

    /**
     * Import transaksi yang masih menunggu konfirmasi pengguna.
     */
    private function importReminders(User $user): int
    {
        $imports = $user->transactionImports()
            ->where('status', TransactionImportStatus::Pending->value)
            ->where('imported_at', '<=', now()->subHours(6))
            ->get();

        return $this->store($user, $imports->map(fn ($import) => [
            'kind' => 'import_pending',
            'dedupe_key' => 'import:'.$import->id,
            'title' => 'Transaksi impor menunggu konfirmasi',
            'body' => trim(($import->parsed_merchant ?? $import->source_type).' '.($import->parsed_amount ?? '')),
            'meta' => ['transaction_import_id' => $import->id],
        ])->all());
    }

    /**
     * Ringkasan harian kemarin, dikirim setelah jam ringkasan tiba.
     */
    private function dailySummary(User $user, UserSetting $settings, CarbonImmutable $now): int
    {
        $summaryTime = substr((string) ($settings->daily_summary_time ?? '20:00:00'), 0, 5);

        if ($now->format('H:i') < $summaryTime) {
            return 0;
        }

        $day = $now->subDay();
        [$from, $to] = Clock::dayRange($day->toDateString(), $user->time_zone);

        $tasks = $user->tasks()->whereBetween('due_at', [$from, $to]);
        $income = $user->transactions()->confirmed()
            ->whereBetween('transaction_at', [$from, $to])
            ->where('transaction_type', 'income')
            ->sum('amount');
        $expense = $user->transactions()->confirmed()
            ->whereBetween('transaction_at', [$from, $to])
            ->where('transaction_type', 'expense')
            ->sum('amount');

        return $this->store($user, [[
            'kind' => 'daily_summary',
            'dedupe_key' => 'daily:'.$day->toDateString(),
            'title' => 'Ringkasan '.$day->toDateString(),
            'body' => sprintf(
                '%d tugas, %d selesai, masuk %s, keluar %s',
                (clone $tasks)->count(),
                (clone $tasks)->whereNotNull('completed_at')->count(),
                Money::format((string) ($income ?? '0')),
                Money::format((string) ($expense ?? '0')),
            ),
            'meta' => ['date' => $day->toDateString()],
        ]]);
    }

    /**
     * @param  list<array{kind: string, dedupe_key: string, title: string, body?: ?string, meta?: ?array}>  $items
     */
    private function store(User $user, array $items): int
    {
        $created = 0;

        foreach ($items as $item) {
            $notification = AppNotification::firstOrCreate(
                ['user_id' => $user->id, 'dedupe_key' => $item['dedupe_key']],
                [
                    'kind' => $item['kind'],
                    'title' => $item['title'],
                    'body' => $item['body'] ?? null,
                    'meta' => $item['meta'] ?? null,
                ],
            );

            $created += $notification->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }
}
