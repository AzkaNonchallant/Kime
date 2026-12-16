<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string'],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('task_categories', 'id')->where('user_id', $this->user()->id),
            ],
            'parent_task_id' => [
                'nullable',
                'integer',
                Rule::exists('tasks', 'id')->where('user_id', $this->user()->id),
            ],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'starts_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'reminder_at' => ['nullable', 'date', 'before_or_equal:due_at'],
            'sort_order' => ['nullable', 'integer'],
            'recurrence' => ['nullable', 'array'],
            'recurrence.frequency' => ['required_with:recurrence', 'string', Rule::in(['daily', 'weekly'])],
            'recurrence.repeat_interval' => ['nullable', 'integer', 'min:1', 'max:365'],
            'recurrence.start_date' => ['required_with:recurrence', 'date'],
            'recurrence.end_date' => ['nullable', 'date', 'after_or_equal:recurrence.start_date'],
            'recurrence.days_of_week' => ['nullable', 'array'],
            'recurrence.days_of_week.*' => ['integer', 'between:0,6'],
        ];
    }
}
