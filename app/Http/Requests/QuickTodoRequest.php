<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Quick Todo dari iOS Shortcut/Back Tap: hanya judul yang wajib
 * (brief §6.9). Semua field opsional memakai default modul task.
 */
class QuickTodoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string'],
            'due_at' => ['nullable', 'date'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
        ];
    }
}
