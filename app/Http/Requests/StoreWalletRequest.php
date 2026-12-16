<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreWalletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'max:30'],
            'currency' => ['nullable', 'string', 'size:3'],
            'beginning_balance' => ['nullable', 'decimal:0,2'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}
