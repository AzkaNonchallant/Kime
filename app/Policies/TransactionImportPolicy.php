<?php

namespace App\Policies;

use App\Models\TransactionImport;
use App\Models\User;

class TransactionImportPolicy
{
    public function view(User $user, TransactionImport $import): bool
    {
        return $import->user_id === $user->id;
    }

    public function update(User $user, TransactionImport $import): bool
    {
        return $import->user_id === $user->id;
    }

    public function delete(User $user, TransactionImport $import): bool
    {
        return $import->user_id === $user->id;
    }

    /**
     * Konfirmasi hanya untuk import milik sendiri yang belum menjadi transaksi.
     */
    public function confirm(User $user, TransactionImport $import): bool
    {
        return $import->user_id === $user->id;
    }
}
