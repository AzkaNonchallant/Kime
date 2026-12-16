<?php

namespace App\Policies;

use App\Models\FinanceCategory;
use App\Models\User;

class FinanceCategoryPolicy
{
    /**
     * Kategori bawaan (user_id null) boleh dilihat semua pengguna,
     * tetapi hanya kategori milik sendiri yang boleh diubah.
     */
    public function view(User $user, FinanceCategory $category): bool
    {
        return $category->user_id === null || $category->user_id === $user->id;
    }

    public function update(User $user, FinanceCategory $category): bool
    {
        return $category->user_id === $user->id;
    }

    public function delete(User $user, FinanceCategory $category): bool
    {
        return $category->user_id === $user->id;
    }
}
