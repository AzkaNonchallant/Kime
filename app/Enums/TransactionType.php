<?php

namespace App\Enums;

enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Transfer = 'transfer';

    public function affectsIncome(): bool
    {
        return $this === self::Income;
    }

    public function affectsExpense(): bool
    {
        return $this === self::Expense;
    }
}
