<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'name', 'description', 'active', 'start_date', 'finish_date'])]
class Activity extends Model
{
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'start_date' => 'date',
            'finish_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ActivitySchedule::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Jadwal yang berlaku pada tanggal tertentu (null bila tidak dijadwalkan).
     *
     * Perbandingan memakai tanggal kalender, bukan instant, agar tanggal mulai
     * dan selesai tidak bergeser oleh perbedaan zona waktu.
     */
    public function scheduleOn(CarbonImmutable $date): ?ActivitySchedule
    {
        $day = CarbonImmutable::parse($date->toDateString());

        if ($this->start_date && $day->lt(CarbonImmutable::parse($this->start_date->toDateString()))) {
            return null;
        }

        if ($this->finish_date && $day->gt(CarbonImmutable::parse($this->finish_date->toDateString()))) {
            return null;
        }

        return $this->schedules->first(fn (ActivitySchedule $schedule) => $schedule->active
            && $schedule->runsOn($day));
    }

    public function isScheduledOn(CarbonImmutable $date): bool
    {
        return $this->scheduleOn($date) !== null;
    }
}
