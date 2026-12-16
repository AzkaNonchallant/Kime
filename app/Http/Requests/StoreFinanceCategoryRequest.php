<?php

namespace App\Http\Requests;

use App\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFinanceCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('finance_categories', 'name')
                    ->where('user_id', $this->user()->id)
                    ->where('type', $this->input('type')),
            ],
            // Transfer tidak punya kategori: hanya income dan expense.
            'type' => ['required', Rule::in([
                TransactionType::Income->value,
                TransactionType::Expense->value,
            ])],
            'icon' => ['nullable', 'string', 'max:80'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}
