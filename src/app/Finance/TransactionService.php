<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * All movement mutations. The type of a movement never changes.
 *
 * Common rules: amount > 0, date not in the future (America/Guayaquil),
 * account not archived, category not archived and of the kind matching
 * the movement type, nature only on expenses, transfers without category.
 */
class TransactionService
{
    public const NOTE_MAX_LENGTH = 500;

    public function recordIncome(
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
    ): Transaction {
        return $this->recordSingle(TransactionType::Income, $account, $category, $amount, $occurredOn, null, $note);
    }

    public function recordExpense(
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?Nature $nature = null,
        ?string $note = null,
    ): Transaction {
        return $this->recordSingle(TransactionType::Expense, $account, $category, $amount, $occurredOn, $nature, $note);
    }

    /**
     * Move money between two accounts: one transfer_out row on the source and
     * one transfer_in row on the destination, sharing a transfer_id.
     * Paying a credit card is a transfer to it (not an expense); overpaying is
     * allowed. Transfers from a credit card are not allowed.
     */
    public function recordTransfer(
        Account $from,
        Account $to,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
    ): Transfer {
        [$date, $note] = $this->validateTransfer($from, $to, $amount, $occurredOn, $note);

        return DB::transaction(function () use ($from, $to, $amount, $date, $note) {
            $transferId = (string) Str::uuid();

            $out = Transaction::create([
                'account_id' => $from->id,
                'type' => TransactionType::TransferOut,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'note' => $note,
                'transfer_id' => $transferId,
            ]);

            $in = Transaction::create([
                'account_id' => $to->id,
                'type' => TransactionType::TransferIn,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'note' => $note,
                'transfer_id' => $transferId,
            ]);

            return new Transfer($transferId, $out, $in);
        });
    }

    /**
     * Update an income or an expense. Its type is kept; all rules are revalidated.
     */
    public function update(
        Transaction $transaction,
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?Nature $nature = null,
        ?string $note = null,
    ): Transaction {
        $this->ensureNotDeleted($transaction);

        if ($transaction->isTransfer()) {
            throw new FinanceException('Una transferencia se edita con la operación de transferencias.');
        }

        [$date, $note] = $this->validateSingle($transaction->type, $account, $category, $amount, $occurredOn, $nature, $note);

        $transaction->update([
            'account_id' => $account->id,
            'category_id' => $category?->id,
            'amount_cents' => $amount->cents,
            'occurred_on' => $date,
            'nature' => $nature,
            'note' => $note,
        ]);

        return $transaction;
    }

    /**
     * Update both rows of a transfer at once. All rules are revalidated.
     */
    public function updateTransfer(
        Transaction $transaction,
        Account $from,
        Account $to,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
    ): Transfer {
        $this->ensureNotDeleted($transaction);

        if (! $transaction->isTransfer()) {
            throw new FinanceException('El movimiento no es una transferencia.');
        }

        [$date, $note] = $this->validateTransfer($from, $to, $amount, $occurredOn, $note);

        return DB::transaction(function () use ($transaction, $from, $to, $amount, $date, $note) {
            [$out, $in] = $this->transferRows($transaction->transfer_id);

            $out->update([
                'account_id' => $from->id,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'note' => $note,
            ]);

            $in->update([
                'account_id' => $to->id,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'note' => $note,
            ]);

            $transaction->refresh();

            return new Transfer($transaction->transfer_id, $out, $in);
        });
    }

    /**
     * Soft delete a movement. Deleting either row of a transfer deletes both.
     */
    public function delete(Transaction $transaction): void
    {
        $this->ensureNotDeleted($transaction);

        if (! $transaction->isTransfer()) {
            $transaction->delete();

            return;
        }

        DB::transaction(function () use ($transaction) {
            foreach ($this->transferRows($transaction->transfer_id) as $row) {
                $row->delete();
            }

            $transaction->refresh();
        });
    }

    private function recordSingle(
        TransactionType $type,
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?Nature $nature,
        ?string $note,
    ): Transaction {
        [$date, $note] = $this->validateSingle($type, $account, $category, $amount, $occurredOn, $nature, $note);

        return Transaction::create([
            'account_id' => $account->id,
            'category_id' => $category?->id,
            'type' => $type,
            'amount_cents' => $amount->cents,
            'occurred_on' => $date,
            'nature' => $nature,
            'note' => $note,
        ]);
    }

    /**
     * @return array{0: string, 1: string|null} normalized date (Y-m-d) and note
     */
    private function validateSingle(
        TransactionType $type,
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?Nature $nature,
        ?string $note,
    ): array {
        $this->validateAmount($amount);
        $date = $this->validateDate($occurredOn);
        $this->validateAccount($account);

        if ($nature !== null && $type !== TransactionType::Expense) {
            throw new FinanceException('La naturaleza (necesario, gusto, imprevisto) solo aplica a gastos.');
        }

        if ($category !== null) {
            if ($category->isArchived()) {
                throw new FinanceException("La categoría \"{$category->name}\" está archivada.");
            }

            if ($category->kind !== $type->categoryKind()) {
                throw new FinanceException(
                    "La categoría \"{$category->name}\" es de tipo {$category->kind->label()} y no corresponde a un movimiento de tipo {$type->label()}."
                );
            }
        }

        return [$date, $this->cleanNote($note)];
    }

    /**
     * @return array{0: string, 1: string|null} normalized date (Y-m-d) and note
     */
    private function validateTransfer(
        Account $from,
        Account $to,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note,
    ): array {
        if ($from->is($to)) {
            throw new FinanceException('La cuenta de origen y la de destino deben ser distintas.');
        }

        if ($from->isCreditCard()) {
            throw new FinanceException('No se permiten transferencias desde una tarjeta de crédito.');
        }

        $this->validateAmount($amount);
        $date = $this->validateDate($occurredOn);
        $this->validateAccount($from);
        $this->validateAccount($to);

        return [$date, $this->cleanNote($note)];
    }

    private function validateAmount(Money $amount): void
    {
        if (! $amount->isPositive()) {
            throw new FinanceException('El monto debe ser mayor que cero.');
        }
    }

    private function validateDate(DateTimeInterface|string $occurredOn): string
    {
        $date = FinanceClock::toDate($occurredOn);

        if ($date->greaterThan(FinanceClock::today())) {
            throw new FinanceException('No se pueden registrar movimientos con fecha futura.');
        }

        return $date->toDateString();
    }

    private function validateAccount(Account $account): void
    {
        if ($account->isArchived()) {
            throw new FinanceException("La cuenta \"{$account->name}\" está archivada.");
        }
    }

    private function cleanNote(?string $note): ?string
    {
        $note = $note === null ? null : trim($note);

        if ($note === null || $note === '') {
            return null;
        }

        if (mb_strlen($note) > self::NOTE_MAX_LENGTH) {
            throw new FinanceException('La nota no puede superar '.self::NOTE_MAX_LENGTH.' caracteres.');
        }

        return $note;
    }

    private function ensureNotDeleted(Transaction $transaction): void
    {
        if ($transaction->trashed()) {
            throw new FinanceException('El movimiento ya fue eliminado y no se puede modificar.');
        }
    }

    /**
     * @return array{0: Transaction, 1: Transaction} the transfer_out and transfer_in rows
     */
    private function transferRows(string $transferId): array
    {
        $rows = Transaction::where('transfer_id', $transferId)->lockForUpdate()->get();

        $out = $rows->firstWhere('type', TransactionType::TransferOut);
        $in = $rows->firstWhere('type', TransactionType::TransferIn);

        if ($out === null || $in === null) {
            throw new FinanceException('La transferencia está incompleta o ya fue eliminada.');
        }

        return [$out, $in];
    }
}
