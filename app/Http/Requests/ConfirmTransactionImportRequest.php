<?php

namespace App\Http\Requests;

use App\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmTransactionImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Import tidak pernah otomatis menjadi transaksi sah: pengguna harus
     * memilih jenis transaksi dan dompet pada saat konfirmasi.
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(TransactionType::class)],
            'wallet_id' => [
                'required',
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
            'amount' => ['nullable', 'decimal:0,2', 'gt:0'],
            'merchant' => ['nullable', 'string', 'max:180'],
            'occurred_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string'],
        ];
    }
}
