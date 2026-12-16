<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class SocialLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'in:apple,google'],
            'id_token' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'time_zone' => ['nullable', 'string', 'timezone'],
        ];
    }
}
