<?php

namespace App\Finance;

/**
 * What a payment template expects: an expense, an income, or a contribution
 * (a transfer to an investment account).
 */
enum PaymentKind: string
{
    case Expense = 'expense';
    case Income = 'income';
    case Contribution = 'contribution';

    public function label(): string
    {
        return match ($this) {
            self::Expense => 'Gasto',
            self::Income => 'Ingreso',
            self::Contribution => 'Aporte a ahorro o inversión',
        };
    }

    /**
     * Category kind a template of this kind may use (none for contributions).
     */
    public function categoryKind(): ?CategoryKind
    {
        return match ($this) {
            self::Expense => CategoryKind::Expense,
            self::Income => CategoryKind::Income,
            self::Contribution => null,
        };
    }

    /**
     * Verb used in verdicts: "Pagaste", "Recibiste", "Aportaste".
     */
    public function verb(): string
    {
        return match ($this) {
            self::Expense => 'Pagaste',
            self::Income => 'Recibiste',
            self::Contribution => 'Aportaste',
        };
    }
}
