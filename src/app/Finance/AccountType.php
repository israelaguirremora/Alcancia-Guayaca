<?php

namespace App\Finance;

enum AccountType: string
{
    case Cash = 'cash';
    case Savings = 'savings';
    case Checking = 'checking';
    case CreditCard = 'credit_card';
    case Investment = 'investment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::Savings => 'Ahorros',
            self::Checking => 'Corriente',
            self::CreditCard => 'Tarjeta de crédito',
            self::Investment => 'Inversión / fideicomiso',
            self::Other => 'Otro',
        };
    }

    public function isCreditCard(): bool
    {
        return $this === self::CreditCard;
    }

    /**
     * Whether an operation may leave the account below zero (overdraft).
     * Only checking accounts. Credit cards do not apply: their balance is debt.
     */
    public function allowsNegativeBalance(): bool
    {
        return $this === self::Checking;
    }

    public function countsAsAvailableByDefault(): bool
    {
        return ! in_array($this, [self::CreditCard, self::Investment], true);
    }
}
