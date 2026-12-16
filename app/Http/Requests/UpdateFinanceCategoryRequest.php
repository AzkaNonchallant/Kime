<?php

namespace App\Http\Requests;

use App\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFinanceCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $category = $this->route('finance_category');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('finance_categories', 'name')
                    ->where('user_id', $this->user()->id)
                    ->where('type', $this->input('type', $category?->type))
                    ->ignore($category?->id),
            ],
            'type' => ['sometimes', 'required', Rule::in([
                TransactionType::Income->value,
                TransactionType::Expense->value,
            ])],
            'icon' => ['nullable', 'string', 'max:80'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
