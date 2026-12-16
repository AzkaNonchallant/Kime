<?php

namespace App\Policies;

use App\Models\ExerciseMovement;
use App\Models\User;

class ExerciseMovementPolicy
{
    /**
     * Gerakan bawaan aplikasi (user_id null) boleh dilihat semua pengguna,
     * tetapi hanya gerakan milik sendiri yang boleh diubah.
     */
    public function view(User $user, ExerciseMovement $movement): bool
    {
        return $movement->user_id === null || $movement->user_id === $user->id;
    }

    public function update(User $user, ExerciseMovement $movement): bool
    {
        return $movement->user_id === $user->id;
    }

    public function delete(User $user, ExerciseMovement $movement): bool
    {
        return $movement->user_id === $user->id;
    }
}
