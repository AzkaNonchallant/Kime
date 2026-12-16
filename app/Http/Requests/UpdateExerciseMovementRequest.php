<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateExerciseMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'body_part' => ['nullable', 'string', 'max:80'],
            'tools' => ['nullable', 'string', 'max:100'],
            'instruction' => ['nullable', 'string'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
