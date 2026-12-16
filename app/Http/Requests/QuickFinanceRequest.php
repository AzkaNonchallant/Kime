<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Quick Finance dari iOS Shortcut: jenis, nominal, dan dompet saja.
 * Dompet boleh dikosongkan bila pengguna hanya punya satu dompet aktif.
 */
class QuickFinanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['income', 'expense', 'transfer'])],
            'amount' => ['required', 'decimal:0,2', 'gt:0'],
            'wallet_id' => [
                'nullable',
                'integer',
                Rule::exists('wallet', 'id')->where('user_id', $this->user()->id),
            ],
            'destination_wallet_id' => [
                'nullable',
                'required_if:type,transfer',
                'integer',
                'different:wallet_id',
                Rule::exists('wallet', 'id')->where('user_id', $this->user()->id),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('finance_categories', 'id')->where(
                    fn ($query) => $query->where('user_id', $this->user()->id)->orWhereNull('user_id')
                ),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
            'occurred_at' => ['nullable', 'date'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }
}
