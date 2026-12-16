<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTransactionImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'parsed_amount' => ['nullable', 'decimal:0,2', 'gt:0'],
            'parsed_currency' => ['nullable', 'string', 'size:3'],
            'parsed_merchant' => ['nullable', 'string', 'max:180'],
            'parsed_transaction_at' => ['nullable', 'date'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
