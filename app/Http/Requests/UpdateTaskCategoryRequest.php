<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                Rule::unique('task_categories', 'name')
                    ->where('user_id', $this->user()->id)
                    ->ignore($this->route('task_category')),
            ],
            'icon' => ['nullable', 'string', 'max:80'],
            'orders' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
