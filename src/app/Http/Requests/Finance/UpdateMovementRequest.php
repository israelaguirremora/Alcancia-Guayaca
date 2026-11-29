<?php

namespace App\Http\Requests\Finance;

use App\Finance\TransactionType;
use App\Models\Transaction;

/**
 * The type of a movement is not editable: it comes from the stored movement,
 * and a "type" field sent by the client is ignored.
 */
class UpdateMovementRequest extends MovementRequest
{
    public function movementType(): ?string
    {
        /** @var Transaction $transaction */
        $transaction = $this->route('transaction');

        return match ($transaction->type) {
            TransactionType::Expense => self::EXPENSE,
            TransactionType::Income => self::INCOME,
            TransactionType::TransferIn, TransactionType::TransferOut => self::TRANSFER,
        };
    }
}
