<?php

namespace App\Http\Requests\Concerns;

/**
 * Aturan gerakan + set untuk sesi latihan.
 *
 * Dipakai oleh Store dan Update agar payload sesi custom punya bentuk yang
 * sama di kedua endpoint.
 */
trait ValidatesSessionMovements
{
    protected function movementRules(): array
    {
        return [
            'movements' => ['sometimes', 'array'],
            'movements.*.movement_name' => ['required_with:movements', 'string', 'max:150'],
            'movements.*.exercise_movement_id' => ['nullable', 'integer', 'exists:exercise_movement,id'],
            'movements.*.notes' => ['nullable', 'string', 'max:500'],
            'movements.*.sets' => ['sometimes', 'array'],
            'movements.*.sets.*.set_number' => ['nullable', 'integer', 'min:1', 'max:99'],
            'movements.*.sets.*.weight' => ['nullable', 'decimal:0,2', 'min:0'],
            'movements.*.sets.*.reps' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'movements.*.sets.*.completed' => ['nullable', 'boolean'],
            'movements.*.sets.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
