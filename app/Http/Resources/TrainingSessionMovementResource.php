<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingSessionMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exercise_movement_id' => $this->exercise_movement_id,
            // Snapshot nama gerakan: histori tetap terbaca walau master berubah.
            'movement_name' => $this->movement_name,
            'sort_order' => $this->sort_order,
            'notes' => $this->notes,
            'sets' => TrainingSetResource::collection($this->whenLoaded('sets')),
        ];
    }
}
