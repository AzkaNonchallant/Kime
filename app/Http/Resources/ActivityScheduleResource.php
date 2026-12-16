<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'frequency' => $this->frequency,
            'repeat_interval' => $this->repeat_interval,
            'start_time' => $this->start_time ? substr((string) $this->start_time, 0, 8) : null,
            'duration_minutes' => $this->duration_minutes,
            'active' => $this->active,
            'days_of_week' => $this->whenLoaded('days', fn () => $this->days->pluck('day_of_week')->values()),
        ];
    }
}
