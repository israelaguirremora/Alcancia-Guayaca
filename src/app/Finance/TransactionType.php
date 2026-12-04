<?php

namespace App\Finance;

enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    /** Money back for an expense (refund_of_id); adds to its destination account. */
    case Refund = 'refund';

    public function label(): string
    {
        return match ($this) {
            self::Income => 'Ingreso',
            self::Expense => 'Gasto',
            self::TransferIn => 'Transferencia entrante',
            self::TransferOut => 'Transferencia saliente',
            self::Refund => 'Reembolso',
        };
    }

    /**
     * Sign this movement contributes to the account balance.
     */
    public function sign(): int
    {
        return match ($this) {
            self::Income, self::TransferIn, self::Refund => 1,
            self::Expense, self::TransferOut => -1,
        };
    }

    public function isTransfer(): bool
    {
        return $this === self::TransferIn || $this === self::TransferOut;
    }

    /**
     * Category kind a movement of this type must use, or null for transfers
     * and refunds (which never have a category: a refund derives it from
     * its expense).
     */
    public function categoryKind(): ?CategoryKind
    {
        return match ($this) {
            self::Income => CategoryKind::Income,
            self::Expense => CategoryKind::Expense,
            self::TransferIn, self::TransferOut, self::Refund => null,
        };
    }
}
