<?php

namespace App\Policies;

use App\Models\ExerciseProgram;
use App\Models\User;

class ExerciseProgramPolicy
{
    public function view(User $user, ExerciseProgram $program): bool
    {
        return $program->user_id === $user->id;
    }

    public function update(User $user, ExerciseProgram $program): bool
    {
        return $program->user_id === $user->id;
    }

    public function delete(User $user, ExerciseProgram $program): bool
    {
        return $program->user_id === $user->id;
    }
}
