<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingSetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'set_number' => $this->set_number,
            'weight' => $this->weight === null ? null : (string) $this->weight,
            'reps' => $this->reps,
            'completed' => $this->completed,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'notes' => $this->notes,
        ];
    }
}
