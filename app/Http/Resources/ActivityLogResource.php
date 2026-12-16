<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $zone = $request->user()?->time_zone ?: config('app.timezone');

        return [
            'id' => $this->id,
            'activity_id' => $this->activity_id,
            'date' => $this->date?->toDateString(),
            'status' => $this->status?->value,
            'notes' => $this->notes,
            'assessed_at' => $this->assessed_at?->setTimezone($zone)->toIso8601String(),
        ];
    }
}
