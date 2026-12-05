<?php

namespace App\Http\Requests\Finance;

use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Models\Transaction;
use App\Rules\OwnedRecord;
use Closure;

class StoreRefundRequest extends RefundRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'refund_of_id' => ['required', 'integer', new OwnedRecord(Transaction::class), $this->expenseOnly(...)],
            ...parent::rules(),
        ];
    }

    public function expense(): Transaction
    {
        return Transaction::findOrFail($this->validated('refund_of_id'));
    }

    private function expenseOnly(string $attribute, mixed $value, Closure $fail): void
    {
        $movement = is_numeric($value) ? Transaction::find((int) $value) : null;

        if ($movement !== null && $movement->type !== TransactionType::Expense) {
            $fail('Solo se pueden reembolsar gastos.');
        } elseif ($movement !== null && $movement->isFee()) {
            $fail(TransactionService::FEE_NOT_REFUNDABLE);
        }
    }
}
