<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['task_id', 'frequency', 'repeat_interval', 'start_date', 'end_date', 'next_at'])]
class TaskRecurrence extends Model
{
    protected function casts(): array
    {
        return [
            'repeat_interval' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'next_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function days(): HasMany
    {
        return $this->hasMany(TaskRecurrenceDay::class);
    }

    /**
     * Apakah aturan pengulangan menghasilkan kejadian pada tanggal tertentu.
     *
     * Perbandingan memakai tanggal kalender (bukan instant). Interval dihitung
     * dari start_date sehingga pola stabil dan kejadian pertama tidak terlewat.
     */
    public function occursOn(CarbonImmutable $date): bool
    {
        $day = CarbonImmutable::parse($date->toDateString());
        $start = CarbonImmutable::parse($this->start_date->toDateString());

        if ($day->lt($start)) {
            return false;
        }

        if ($this->end_date && $day->gt(CarbonImmutable::parse($this->end_date->toDateString()))) {
            return false;
        }

        $interval = max(1, $this->repeat_interval ?? 1);

        if ($interval > 1 && (int) $start->diffInDays($day) % $interval !== 0) {
            return false;
        }

        if ($this->frequency === 'daily') {
            return true;
        }

        return $this->days->contains(fn (TaskRecurrenceDay $day) => $day->day_of_week === $date->dayOfWeek);
    }

    /**
     * Tanggal-tanggal kemunculan aturan dalam rentang (inklusif).
     *
     * @return list<string>
     */
    public function occurrencesBetween(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = CarbonImmutable::parse($this->start_date->toDateString());
        $end = $this->end_date ? CarbonImmutable::parse($this->end_date->toDateString()) : null;

        $cursor = CarbonImmutable::parse($from->toDateString())->max($start);
        $last = $end ? CarbonImmutable::parse($to->toDateString())->min($end) : CarbonImmutable::parse($to->toDateString());

        $dates = [];

        // Batasi jumlah iterasi agar rentang ekstrem tidak membebani server.
        for ($i = 0; $cursor->lte($last) && $i < 400; $i++, $cursor = $cursor->addDay()) {
            if ($this->occursOn($cursor)) {
                $dates[] = $cursor->toDateString();
            }
        }

        return $dates;
    }
}
