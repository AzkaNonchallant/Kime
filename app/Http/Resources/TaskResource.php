<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $zone = $request->user()?->time_zone ?: config('app.timezone');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category_id' => $this->task_category_id,
            'category' => new TaskCategoryResource($this->whenLoaded('category')),
            'parent_task_id' => $this->parent_task_id,
            'priority' => $this->priority?->value,
            'status' => $this->status?->value,
            'starts_at' => $this->starts_at?->setTimezone($zone)->toIso8601String(),
            'due_at' => $this->due_at?->setTimezone($zone)->toIso8601String(),
            'reminder_at' => $this->reminder_at?->setTimezone($zone)->toIso8601String(),
            'completed_at' => $this->completed_at?->setTimezone($zone)->toIso8601String(),
            'sort_order' => $this->sort_order,
            'recurrence' => new TaskRecurrenceResource($this->whenLoaded('recurrence')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
