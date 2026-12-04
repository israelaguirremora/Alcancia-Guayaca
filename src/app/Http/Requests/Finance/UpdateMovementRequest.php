<?php

namespace App\Http\Requests\Finance;

use App\Finance\TransactionType;
use App\Models\Transaction;
use Illuminate\Validation\Validator;

/**
 * The type of a movement is not editable: it comes from the stored movement,
 * and a "type" field sent by the client is ignored. A refund is edited with
 * refunds.update, never here.
 */
class UpdateMovementRequest extends MovementRequest
{
    public const REFUND_MESSAGE = 'Un reembolso se edita desde su propio formulario.';

    public function movementType(): ?string
    {
        return match ($this->transaction()->type) {
            TransactionType::Expense => self::EXPENSE,
            TransactionType::Income => self::INCOME,
            TransactionType::TransferIn, TransactionType::TransferOut => self::TRANSFER,
            TransactionType::Refund => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->transaction()->isRefund() ? [] : parent::rules();
    }

    public function withValidator(Validator $validator): void
    {
        if ($this->transaction()->isRefund()) {
            $validator->after(fn (Validator $validator) => $validator->errors()->add('form', self::REFUND_MESSAGE));
        }
    }

    private function transaction(): Transaction
    {
        /** @var Transaction $transaction */
        $transaction = $this->route('transaction');

        return $transaction;
    }
}
