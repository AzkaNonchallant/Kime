<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'source_type' => ['required', Rule::in(['sms', 'email', 'api', 'manual'])],
            // Kunci idempotensi mencegah import ganda dari automation yang diulang.
            'idempotency_key' => ['required', 'string', 'max:120'],
            'external_reference' => ['nullable', 'string', 'max:191'],
            'parsed_amount' => ['nullable', 'decimal:0,2', 'gt:0'],
            'parsed_currency' => ['nullable', 'string', 'size:3'],
            'parsed_merchant' => ['nullable', 'string', 'max:180'],
            'parsed_transaction_at' => ['nullable', 'date'],
            'confidence' => ['nullable', 'decimal:0,2', 'between:0,1'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
