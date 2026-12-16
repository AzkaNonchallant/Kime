<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $zone = $request->user()?->time_zone ?: config('app.timezone');

        return [
            'id' => $this->id,
            'session_name' => $this->session_name,
            'scheduled_date' => $this->scheduled_date?->toDateString(),
            'scheduled_time' => $this->scheduled_time ? substr((string) $this->scheduled_time, 0, 8) : null,
            'exercise_program_day_id' => $this->exercise_program_day_id,
            'status' => $this->status?->value,
            'started_at' => $this->started_at?->setTimezone($zone)->toIso8601String(),
            'completed_at' => $this->completed_at?->setTimezone($zone)->toIso8601String(),
            'duration_seconds' => $this->duration_seconds,
            'notes' => $this->notes,
            'movements' => TrainingSessionMovementResource::collection($this->whenLoaded('movements')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
