<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'active' => ['sometimes', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'finish_date' => ['nullable', 'date'],
        ];
    }
}
