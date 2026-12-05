<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Support\SpanishDate;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * All movement mutations. The type of a movement never changes.
 *
 * Common rules: amount > 0, date not in the future (America/Guayaquil),
 * account not archived, category not archived and of the kind matching
 * the movement type, nature only on expenses, transfers without category.
 *
 * Balance rule: an operation may not leave an account that does not allow a
 * negative balance (see AccountType::allowsNegativeBalance; credit cards do
 * not apply) below zero, compared against today's balance (all movements).
 * An operation that does not worsen an already negative account is allowed.
 *
 * Refunds: a refund belongs to one active expense of the same user
 * (refund_of_id) and adds to its destination account (any active account,
 * cards included). The active refunds of an expense never exceed its amount
 * and are never dated before it. The expense row is locked (FOR UPDATE)
 * while its refunds are checked and written, so concurrent refunds cannot
 * go over the remaining amount.
 *
 * Transfer fees: an optional fixed fee on an expense that pays an occurrence
 * or on a transfer is a separate expense row (fee_of_id) on the parent's
 * source account, same date, category "Comisiones bancarias", nature
 * necessary. It is written in the same database transaction and under the
 * same balance guard as its parent (the source must cover amount + fee),
 * follows the parent's date and source account, and is soft deleted with
 * it. A fee row is never edited, deleted or refunded on its own, and is
 * never the parent of another fee. Which expenses may carry a fee in the
 * forms is decided by the form requests; this service accepts a fee on any
 * expense or transfer.
 */
class TransactionService
{
    public const NOTE_MAX_LENGTH = 500;

    public const REFUND_ONLY_EXPENSES = 'Solo se pueden reembolsar gastos.';

    public const REFUND_FULLY_REFUNDED = 'El gasto ya fue reembolsado por completo.';

    public const REFUND_MISSING_EXPENSE = 'El gasto seleccionado no existe.';

    public const EXPENSE_HAS_REFUNDS = 'Este gasto tiene reembolsos activos. Da de baja primero los reembolsos.';

    public const FEE_NOTE = 'Comisión de transferencia';

    public const FEE_LOCKED = 'Esta comisión se gestiona desde su movimiento principal: edítalo o dalo de baja ahí.';

    public const FEE_NOT_REFUNDABLE = 'Una comisión de transferencia no se puede reembolsar.';

    public const FEE_NOT_ALLOWED = 'La comisión de transferencia solo aplica a pagos y transferencias.';

    public const FEE_CHAIN = 'Una comisión no puede tener su propia comisión.';

    public function __construct(
        private BalanceService $balances,
        private CategoryService $categories,
    ) {}

    public function recordIncome(
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
    ): Transaction {
        return $this->recordSingle(TransactionType::Income, $account, $category, $amount, $occurredOn, null, $note);
    }

    /**
     * @param  Money|null  $fee  optional transfer fee (null or zero: none)
     */
    public function recordExpense(
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?Nature $nature = null,
        ?string $note = null,
        ?Money $fee = null,
    ): Transaction {
        return $this->recordSingle(TransactionType::Expense, $account, $category, $amount, $occurredOn, $nature, $note, $fee);
    }

    /**
     * Move money between two accounts: one transfer_out row on the source and
     * one transfer_in row on the destination, sharing a transfer_id.
     * Paying a credit card is a transfer to it (not an expense); overpaying is
     * allowed. Transfers from a credit card are not allowed. An optional fee
     * is charged to the source account on top of $amount (what arrives).
     */
    public function recordTransfer(
        Account $from,
        Account $to,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
        ?Money $fee = null,
    ): Transfer {
        [$date, $note] = $this->validateTransfer($from, $to, $amount, $occurredOn, $note);

        return $this->guardBalances([$from, $to], function () use ($from, $to, $amount, $date, $note, $fee) {
            $transferId = (string) Str::uuid();

            $out = Transaction::create([
                'user_id' => $from->user_id,
                'account_id' => $from->id,
                'type' => TransactionType::TransferOut,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'note' => $note,
                'transfer_id' => $transferId,
            ]);

            $in = Transaction::create([
                'user_id' => $from->user_id,
                'account_id' => $to->id,
                'type' => TransactionType::TransferIn,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'note' => $note,
                'transfer_id' => $transferId,
            ]);

            $this->syncFee($out, $fee);

            return new Transfer($transferId, $out, $in);
        });
    }

    /**
     * Update an income or an expense. Its type is kept; all rules are revalidated.
     * The fee of an expense is set to $fee: changed, added, or removed when
     * null or zero.
     */
    public function update(
        Transaction $transaction,
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?Nature $nature = null,
        ?string $note = null,
        ?Money $fee = null,
    ): Transaction {
        $this->ensureNotDeleted($transaction);
        $this->ensureNotFee($transaction);

        if ($transaction->isTransfer()) {
            throw new FinanceException('Una transferencia se edita con la operación de transferencias.');
        }

        if ($transaction->isRefund()) {
            throw new FinanceException('Un reembolso se edita con la operación de reembolsos.');
        }

        $this->ensureSameOwner($transaction, $account);
        [$date, $note] = $this->validateSingle($transaction->type, $account, $category, $amount, $occurredOn, $nature, $note);

        return $this->guardBalances([$transaction->account, $account], function () use ($transaction, $account, $category, $amount, $date, $nature, $note, $fee) {
            if ($transaction->type === TransactionType::Expense) {
                $this->ensureExpenseCoversRefunds($transaction, $amount, $date);
            }

            $transaction->update([
                'account_id' => $account->id,
                'category_id' => $category?->id,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'nature' => $nature,
                'note' => $note,
            ]);

            $this->syncFee($transaction, $fee);

            // The cached relation may point to the previous account.
            $transaction->unsetRelation('account');

            return $transaction;
        });
    }

    /**
     * Update both rows of a transfer at once. All rules are revalidated. The
     * fee is set to $fee: changed, added, or removed when null or zero.
     */
    public function updateTransfer(
        Transaction $transaction,
        Account $from,
        Account $to,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
        ?Money $fee = null,
    ): Transfer {
        $this->ensureNotDeleted($transaction);

        if (! $transaction->isTransfer()) {
            throw new FinanceException('El movimiento no es una transferencia.');
        }

        $this->ensureSameOwner($transaction, $from);
        [$date, $note] = $this->validateTransfer($from, $to, $amount, $occurredOn, $note);

        $current = Account::whereIn('id', Transaction::where('transfer_id', $transaction->transfer_id)->select('account_id'))->get()->all();

        return $this->guardBalances([...$current, $from, $to], function () use ($transaction, $from, $to, $amount, $date, $note, $fee) {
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

            $this->syncFee($out, $fee);

            $transaction->refresh();

            return new Transfer($transaction->transfer_id, $out, $in);
        });
    }

    /**
     * Soft delete a movement. Deleting either row of a transfer deletes both.
     * The fee of the movement is deleted with it.
     */
    public function delete(Transaction $transaction): void
    {
        $this->ensureNotDeleted($transaction);
        $this->ensureNotFee($transaction);

        // A rejected delete rolls the database back, but Eloquent already set
        // deleted_at on this instance: put its in-memory state back too.
        $attributes = $transaction->getAttributes();
        $original = $transaction->getRawOriginal();

        try {
            $this->runDelete($transaction);
        } catch (Throwable $exception) {
            $transaction->setRawAttributes($original, true);
            $transaction->setRawAttributes($attributes);

            throw $exception;
        }
    }

    private function runDelete(Transaction $transaction): void
    {
        if (! $transaction->isTransfer()) {
            $this->guardBalances([$transaction->account], function () use ($transaction) {
                if ($transaction->type === TransactionType::Expense) {
                    $this->lockExpense($transaction->id);

                    if ($transaction->refunds()->exists()) {
                        throw new FinanceException(self::EXPENSE_HAS_REFUNDS);
                    }
                }

                $this->syncFee($transaction, null);
                $transaction->delete();
            }, deleting: true);

            return;
        }

        $accounts = Account::whereIn('id', Transaction::where('transfer_id', $transaction->transfer_id)->select('account_id'))->get()->all();

        $this->guardBalances($accounts, function () use ($transaction) {
            $rows = $this->transferRows($transaction->transfer_id);
            $this->syncFee($rows[0], null);

            foreach ($rows as $row) {
                $row->delete();
            }

            $transaction->refresh();
        }, deleting: true);
    }

    /**
     * Refund (part of) an expense into an active account of the same user
     * (cards included: the debt drops). Category and nature are not copied:
     * they are derived from the expense through refund_of_id.
     */
    public function recordRefund(
        Transaction $expense,
        Account $destination,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
    ): Transaction {
        [$date, $note] = $this->validateRefundInput($destination, $amount, $occurredOn, $note);

        return DB::transaction(function () use ($expense, $destination, $amount, $date, $note) {
            // An expense of another user is not found, like a missing one.
            $locked = $this->validateRefundOf($expense->id, $amount, $date);
            $this->ensureSameOwner($locked, $destination);

            return $this->guardBalances([$destination], fn () => Transaction::create([
                'user_id' => $locked->user_id,
                'account_id' => $destination->id,
                'type' => TransactionType::Refund,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'note' => $note,
                'refund_of_id' => $locked->id,
            ]));
        });
    }

    /**
     * Change the amount, date, destination account or note of a refund. Its
     * expense and its type never change. Lowering it or moving it to another
     * account is subject to the negative balance guard.
     */
    public function updateRefund(
        Transaction $refund,
        Account $destination,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?string $note = null,
    ): Transaction {
        $this->ensureNotDeleted($refund);

        if (! $refund->isRefund()) {
            throw new FinanceException('El movimiento no es un reembolso.');
        }

        $this->ensureSameOwner($refund, $destination);
        [$date, $note] = $this->validateRefundInput($destination, $amount, $occurredOn, $note);

        return DB::transaction(function () use ($refund, $destination, $amount, $date, $note) {
            $this->validateRefundOf($refund->refund_of_id, $amount, $date, $refund->id);

            return $this->guardBalances([$refund->account, $destination], function () use ($refund, $destination, $amount, $date, $note) {
                $refund->update([
                    'account_id' => $destination->id,
                    'amount_cents' => $amount->cents,
                    'occurred_on' => $date,
                    'note' => $note,
                ]);

                $refund->unsetRelation('account');

                return $refund;
            });
        });
    }

    /**
     * What is still refundable of an expense: its amount minus its active
     * refunds (optionally ignoring one refund, the one being edited).
     */
    public function refundableCents(Transaction $expense, ?int $exceptRefundId = null): int
    {
        return $expense->amount_cents - (int) $expense->refunds()
            ->when($exceptRefundId !== null, fn ($query) => $query->whereKeyNot($exceptRefundId))
            ->sum('amount_cents');
    }

    /**
     * @return array{0: string, 1: string|null} normalized date (Y-m-d) and note
     */
    private function validateRefundInput(Account $destination, Money $amount, DateTimeInterface|string $occurredOn, ?string $note): array
    {
        $this->validateAmount($amount);
        $date = $this->validateDate($occurredOn);
        $this->validateAccount($destination);

        return [$date, $this->cleanNote($note)];
    }

    /**
     * Lock the expense and check a refund of $amount on $date against it.
     * Must run inside a database transaction.
     */
    private function validateRefundOf(?int $expenseId, Money $amount, string $date, ?int $exceptRefundId = null): Transaction
    {
        $expense = $expenseId === null ? null : $this->lockExpense($expenseId);

        if ($expense === null) {
            throw new FinanceException(self::REFUND_MISSING_EXPENSE);
        }

        if ($expense->type !== TransactionType::Expense) {
            throw new FinanceException(self::REFUND_ONLY_EXPENSES);
        }

        if ($expense->isFee()) {
            throw new FinanceException(self::FEE_NOT_REFUNDABLE);
        }

        $remaining = $this->refundableCents($expense, $exceptRefundId);

        if ($remaining <= 0) {
            throw new FinanceException(self::REFUND_FULLY_REFUNDED);
        }

        if ($amount->cents > $remaining) {
            throw new FinanceException('El reembolso supera lo reembolsable ('.Money::fromCents($remaining)->format().').');
        }

        if ($date < $expense->occurred_on->toDateString()) {
            throw new FinanceException('El reembolso no puede ser anterior al gasto ('.SpanishDate::long($expense->occurred_on).').');
        }

        return $expense;
    }

    /**
     * An expense with active refunds keeps an amount of at least what was
     * refunded and a date not after its first refund.
     */
    private function ensureExpenseCoversRefunds(Transaction $expense, Money $amount, string $date): void
    {
        $this->lockExpense($expense->id);

        $refunds = $expense->refunds()
            ->selectRaw('COALESCE(SUM(amount_cents), 0) AS total, MIN(occurred_on) AS first_on')
            ->toBase()
            ->first();

        $refunded = (int) $refunds->total;

        if ($amount->cents < $refunded) {
            throw new FinanceException('El monto del gasto no puede ser menor que lo ya reembolsado ('.Money::fromCents($refunded)->format().').');
        }

        if ($refunds->first_on !== null && $date > $refunds->first_on) {
            throw new FinanceException('La fecha del gasto no puede ser posterior a su primer reembolso ('.SpanishDate::long(FinanceClock::toDate($refunds->first_on)).').');
        }
    }

    /**
     * Lock an active movement row of the current owner (FOR UPDATE) until the
     * enclosing transaction ends. Null when it does not exist, belongs to
     * another user or was soft deleted.
     */
    private function lockExpense(int $id): ?Transaction
    {
        return Transaction::query()->whereKey($id)->lockForUpdate()->first();
    }

    private function recordSingle(
        TransactionType $type,
        Account $account,
        ?Category $category,
        Money $amount,
        DateTimeInterface|string $occurredOn,
        ?Nature $nature,
        ?string $note,
        ?Money $fee = null,
    ): Transaction {
        [$date, $note] = $this->validateSingle($type, $account, $category, $amount, $occurredOn, $nature, $note);

        return $this->guardBalances([$account], function () use ($type, $account, $category, $amount, $date, $nature, $note, $fee) {
            $transaction = Transaction::create([
                'user_id' => $account->user_id,
                'account_id' => $account->id,
                'category_id' => $category?->id,
                'type' => $type,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'nature' => $nature,
                'note' => $note,
            ]);

            $this->syncFee($transaction, $fee);

            return $transaction;
        });
    }

    /**
     * Make the fee row of $parent match $fee: create, update (amount, and
     * the parent's source account and date) or soft delete it (null or
     * zero). Must run inside the parent's balance guard.
     */
    private function syncFee(Transaction $parent, ?Money $fee): void
    {
        $existing = Transaction::query()->where('fee_of_id', $parent->id)->lockForUpdate()->first();

        if ($fee === null || ! $fee->isPositive()) {
            $existing?->delete();

            return;
        }

        if ($parent->isFee()) {
            throw new FinanceException(self::FEE_CHAIN);
        }

        if ($parent->type !== TransactionType::Expense && $parent->type !== TransactionType::TransferOut) {
            throw new FinanceException(self::FEE_NOT_ALLOWED);
        }

        $attributes = [
            'account_id' => $parent->account_id,
            'amount_cents' => $fee->cents,
            'occurred_on' => $parent->occurred_on->toDateString(),
        ];

        if ($existing !== null) {
            $existing->update($attributes);

            return;
        }

        Transaction::create([
            ...$attributes,
            'user_id' => $parent->user_id,
            'type' => TransactionType::Expense,
            'category_id' => $this->categories->feeCategory()->id,
            'nature' => Nature::Necessary,
            'note' => self::FEE_NOTE,
            'fee_of_id' => $parent->id,
        ]);
    }

    /**
     * Run a mutation in a database transaction and reject it (rolling back)
     * when it leaves a guarded account below zero and worse than before.
     * Balances are today's (all non-deleted movements).
     *
     * @template T
     *
     * @param  array<int, Account|null>  $accounts  accounts the mutation may affect
     * @param  Closure(): T  $mutation
     * @return T
     */
    private function guardBalances(array $accounts, Closure $mutation, bool $deleting = false): mixed
    {
        return DB::transaction(function () use ($accounts, $mutation, $deleting) {
            $guarded = [];

            foreach ($accounts as $account) {
                if ($account !== null && ! $account->isCreditCard() && ! $account->type->allowsNegativeBalance()) {
                    $guarded[$account->id] = $account;
                }
            }

            $before = $this->balances->balancesCents($guarded);
            $result = $mutation();
            $after = $this->balances->balancesCents($guarded);

            foreach ($guarded as $id => $account) {
                if ($after[$id] < 0 && $after[$id] < $before[$id]) {
                    throw new FinanceException($deleting
                        ? "No se puede dar de baja: dejaría «{$account->name}» con saldo negativo."
                        : "Saldo insuficiente en «{$account->name}»: saldo actual ".Money::fromCents($before[$id])->format().'. ¿Falta registrar un ingreso?');
                }
            }

            return $result;
        });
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
            if ($category->user_id !== $account->user_id) {
                throw new FinanceException('La categoría seleccionada no existe.');
            }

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

        // Both rows of a transfer belong to the same user.
        if ($from->user_id !== $to->user_id) {
            throw new FinanceException('La cuenta seleccionada no existe.');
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

    /**
     * A movement can only point to accounts of its own user.
     */
    private function ensureSameOwner(Transaction $transaction, Account $account): void
    {
        if ($transaction->user_id !== $account->user_id) {
            throw new FinanceException('La cuenta seleccionada no existe.');
        }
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

    private function ensureNotFee(Transaction $transaction): void
    {
        if ($transaction->isFee()) {
            throw new FinanceException(self::FEE_LOCKED);
        }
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
