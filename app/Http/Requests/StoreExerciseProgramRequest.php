<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExerciseProgramRequest extends FormRequest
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
            'days' => ['nullable', 'array'],
            'days.*.day_of_week' => ['required_with:days', 'integer', 'between:0,6'],
            'days.*.day_name' => ['required_with:days', 'string', 'max:100'],
            'days.*.day_type' => ['nullable', Rule::in(['training', 'rest'])],
            'days.*.schedule_time' => ['nullable', 'date_format:H:i:s,H:i'],
            'days.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'days.*.movements' => ['nullable', 'array'],
            'days.*.movements.*.exercise_movement_id' => [
                'required',
                'integer',
                // Gerakan harus milik pengguna atau gerakan bawaan aplikasi.
                Rule::exists('exercise_movement', 'id')->where(
                    fn ($query) => $query->where('user_id', $this->user()->id)->orWhereNull('user_id')
                ),
            ],
            'days.*.movements.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'days.*.movements.*.target_sets' => ['nullable', 'integer', 'min:1', 'max:20'],
            'days.*.movements.*.target_reps' => ['nullable', 'string', 'max:30'],
            'days.*.movements.*.rest_seconds' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'days.*.movements.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
