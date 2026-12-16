<?php

namespace App\Http\Requests;

use App\Enums\ActivityLogStatus;
use App\Models\ActivityLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateActivityLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(ActivityLogStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! $this->has('date')) {
                    return;
                }

                $exists = ActivityLog::query()
                    ->where('activity_id', $this->route('activity')->id)
                    ->whereDate('date', $this->input('date'))
                    ->whereKeyNot($this->route('log')->id)
                    ->exists();

                if ($exists) {
                    $validator->errors()->add(
                        'date',
                        'Kegiatan ini sudah punya catatan pada tanggal tersebut.',
                    );
                }
            },
        ];
    }
}
