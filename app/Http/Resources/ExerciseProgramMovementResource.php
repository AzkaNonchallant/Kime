<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExerciseProgramMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exercise_movement_id' => $this->exercise_movement_id,
            'name' => $this->movement?->name,
            'body_part' => $this->movement?->body_part,
            'sort_order' => $this->sort_order,
            'target_sets' => $this->target_sets,
            'target_reps' => $this->target_reps,
            'rest_seconds' => $this->rest_seconds,
            'notes' => $this->notes,
        ];
    }
}
