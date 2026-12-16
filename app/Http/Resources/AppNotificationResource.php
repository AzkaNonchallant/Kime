<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $zone = $request->user()?->time_zone ?: config('app.timezone');

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'meta' => $this->meta,
            'read_at' => $this->read_at?->setTimezone($zone)->toIso8601String(),
            'created_at' => $this->created_at?->setTimezone($zone)->toIso8601String(),
        ];
    }
}
