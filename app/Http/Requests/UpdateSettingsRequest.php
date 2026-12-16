<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'todo_reminders' => ['sometimes', 'boolean'],
            'workout_reminders' => ['sometimes', 'boolean'],
            'activity_reminders' => ['sometimes', 'boolean'],
            'daily_summary' => ['sometimes', 'boolean'],
            'import_pending' => ['sometimes', 'boolean'],
            'push_enabled' => ['sometimes', 'boolean'],
            'daily_summary_time' => ['sometimes', 'date_format:H:i,H:i:s'],
        ];
    }
}
