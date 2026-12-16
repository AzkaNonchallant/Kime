<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskRecurrenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'frequency' => $this->frequency,
            'repeat_interval' => $this->repeat_interval,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'next_at' => $this->next_at?->toIso8601String(),
            'days_of_week' => $this->whenLoaded('days', fn () => $this->days->pluck('day_of_week')->values()),
        ];
    }
}
