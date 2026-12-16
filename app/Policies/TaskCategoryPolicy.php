<?php

namespace App\Policies;

use App\Models\TaskCategory;
use App\Models\User;

class TaskCategoryPolicy
{
    public function view(User $user, TaskCategory $category): bool
    {
        return $category->user_id === $user->id;
    }

    public function update(User $user, TaskCategory $category): bool
    {
        return $category->user_id === $user->id;
    }

    public function delete(User $user, TaskCategory $category): bool
    {
        return $category->user_id === $user->id;
    }
}
