<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'active' => ['nullable', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'finish_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'schedules' => ['nullable', 'array'],
            'schedules.*.frequency' => ['required_with:schedules', 'string', Rule::in(['daily', 'weekly'])],
            'schedules.*.repeat_interval' => ['nullable', 'integer', 'min:1', 'max:365'],
            'schedules.*.start_time' => ['nullable', 'date_format:H:i:s,H:i'],
            'schedules.*.duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'schedules.*.active' => ['nullable', 'boolean'],
            'schedules.*.days_of_week' => ['nullable', 'array'],
            'schedules.*.days_of_week.*' => ['integer', 'between:0,6'],
        ];
    }
}
