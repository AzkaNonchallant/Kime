<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExerciseProgramDayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'day_of_week' => $this->day_of_week,
            'day_name' => $this->day_name,
            'day_type' => $this->day_type,
            'schedule_time' => $this->schedule_time ? substr((string) $this->schedule_time, 0, 8) : null,
            'sort_order' => $this->sort_order,
            'movements' => ExerciseProgramMovementResource::collection($this->whenLoaded('movements')),
        ];
    }
}
