<?php

namespace App\Http\Requests;

use App\Enums\ActivityLogStatus;
use App\Models\ActivityLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreActivityLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::enum(ActivityLogStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Kolom date disimpan sebagai DATE, jadi perbandingan memakai whereDate.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $exists = ActivityLog::query()
                    ->where('activity_id', $this->route('activity')->id)
                    ->whereDate('date', $this->input('date'))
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
