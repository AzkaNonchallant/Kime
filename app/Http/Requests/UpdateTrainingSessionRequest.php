<?php

namespace App\Http\Requests;

use App\Enums\TrainingSessionStatus;
use App\Http\Requests\Concerns\ValidatesSessionMovements;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTrainingSessionRequest extends FormRequest
{
    use ValidatesSessionMovements;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'session_name' => ['sometimes', 'required', 'string', 'max:150'],
            'scheduled_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'scheduled_time' => ['nullable', 'date_format:H:i:s,H:i'],
            'status' => ['sometimes', 'required', Rule::enum(TrainingSessionStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$this->movementRules(),
        ];
    }
}
