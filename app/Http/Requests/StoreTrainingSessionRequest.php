<?php

namespace App\Http\Requests;

use App\Enums\TrainingSessionStatus;
use App\Http\Requests\Concerns\ValidatesSessionMovements;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class StoreTrainingSessionRequest extends FormRequest
{
    use ValidatesSessionMovements;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // Boleh kosong bila memakai hari program (nama diambil dari snapshot program).
            'session_name' => ['required_without:exercise_program_day_id', 'nullable', 'string', 'max:150'],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'scheduled_time' => ['nullable', 'date_format:H:i:s,H:i'],
            'exercise_program_day_id' => [
                'nullable',
                'integer',
                $this->programDayExists(),
            ],
            'status' => ['nullable', Rule::in([
                TrainingSessionStatus::Scheduled->value,
                TrainingSessionStatus::RestDay->value,
            ])],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$this->movementRules(),
        ];
    }

    /**
     * Hari program harus milik program latihan pengguna sendiri.
     */
    private function programDayExists(): Exists
    {
        return Rule::exists('exercise_program_days', 'id')->where(
            fn ($query) => $query->whereIn(
                'exercise_program_id',
                $this->user()->exercisePrograms()->select('id')
            )
        );
    }
}
