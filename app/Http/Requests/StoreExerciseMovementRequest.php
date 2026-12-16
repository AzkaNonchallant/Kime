<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreExerciseMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'body_part' => ['nullable', 'string', 'max:80'],
            'tools' => ['nullable', 'string', 'max:100'],
            'instruction' => ['nullable', 'string'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}
