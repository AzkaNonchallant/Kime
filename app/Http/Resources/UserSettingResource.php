<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'todo_reminders' => $this->todo_reminders,
            'workout_reminders' => $this->workout_reminders,
            'activity_reminders' => $this->activity_reminders,
            'daily_summary' => $this->daily_summary,
            'import_pending' => $this->import_pending,
            'push_enabled' => $this->push_enabled,
            'daily_summary_time' => $this->daily_summary_time ? substr((string) $this->daily_summary_time, 0, 5) : null,
            'time_zone' => $request->user()?->time_zone,
        ];
    }
}
