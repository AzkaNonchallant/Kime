<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExerciseMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'body_part' => $this->body_part,
            'tools' => $this->tools,
            'instruction' => $this->instruction,
            'active' => $this->active,
            'is_global' => $this->user_id === null,
        ];
    }
}
