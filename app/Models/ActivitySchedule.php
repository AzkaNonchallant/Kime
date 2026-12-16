<?php

namespace App\Models;

use App\Enums\ActivityFrequency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'activity_id',
    'frequency',
    'repeat_interval',
    'start_time',
    'duration_minutes',
    'active',
])]
class ActivitySchedule extends Model
{
    protected function casts(): array
    {
        return [
            'repeat_interval' => 'integer',
            'duration_minutes' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function days(): HasMany
    {
        return $this->hasMany(ActivityScheduleDay::class);
    }

    /**
     * Apakah jadwal ini jatuh pada tanggal tersebut.
     *
     * Semua perbandingan memakai tanggal kalender (bukan instant), karena
     * jadwal kegiatan tidak terikat zona waktu.
     *
     * Bila kegiatan punya tanggal mulai, tanggal itu menjadi titik awal pola dan
     * tidak ada kejadian sebelumnya. Bila tidak, tidak ada batas bawah sama
     * sekali sehingga tanggal lampau tetap punya jadwal.
     */
    public function runsOn(CarbonImmutable $date): bool
    {
        $day = CarbonImmutable::parse($date->toDateString());
        $interval = max(1, $this->repeat_interval ?? 1);

        $startDate = $this->activity?->start_date?->toImmutable();
        $bounded = $startDate !== null;

        if ($bounded) {
            $anchor = CarbonImmutable::parse($startDate->toDateString());

            if ($day->lt($anchor)) {
                return false;
            }
        } else {
            $anchor = CarbonImmutable::parse(
                $this->created_at?->toDateString() ?? $day->toDateString()
            );
        }

        if ($interval > 1) {
            $distance = $bounded
                ? (int) $anchor->diffInDays($day)
                : (int) abs($anchor->diffInDays($day));

            if ($distance % $interval !== 0) {
                return false;
            }
        }

        if ($this->frequency === ActivityFrequency::Daily->value) {
            return true;
        }

        if ($this->frequency === ActivityFrequency::Weekly->value) {
            return $this->days->contains(
                fn (ActivityScheduleDay $day) => $day->day_of_week === $date->dayOfWeek
            );
        }

        return false;
    }
}
