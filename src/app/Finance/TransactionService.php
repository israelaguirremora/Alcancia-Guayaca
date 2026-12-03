<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
 */
class TransactionService
{
    public const NOTE_MAX_LENGTH = 500;

    public function __construct(private BalanceService $balances) {}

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

        return $this->guardBalances([$from, $to], function () use ($from, $to, $amount, $date, $note) {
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

        $this->ensureSameOwner($transaction, $account);
        [$date, $note] = $this->validateSingle($transaction->type, $account, $category, $amount, $occurredOn, $nature, $note);

        return $this->guardBalances([$transaction->account, $account], function () use ($transaction, $account, $category, $amount, $date, $nature, $note) {
            $transaction->update([
                'account_id' => $account->id,
                'category_id' => $category?->id,
                'amount_cents' => $amount->cents,
                'occurred_on' => $date,
                'nature' => $nature,
                'note' => $note,
            ]);

            // The cached relation may point to the previous account.
            $transaction->unsetRelation('account');

            return $transaction;
        });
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

        $this->ensureSameOwner($transaction, $from);
        [$date, $note] = $this->validateTransfer($from, $to, $amount, $occurredOn, $note);

        $current = Account::whereIn('id', Transaction::where('transfer_id', $transaction->transfer_id)->select('account_id'))->get()->all();

        return $this->guardBalances([...$current, $from, $to], function () use ($transaction, $from, $to, $amount, $date, $note) {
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
            $this->guardBalances([$transaction->account], fn () => $transaction->delete(), deleting: true);

            return;
        }

        $accounts = Account::whereIn('id', Transaction::where('transfer_id', $transaction->transfer_id)->select('account_id'))->get()->all();

        $this->guardBalances($accounts, function () use ($transaction) {
            foreach ($this->transferRows($transaction->transfer_id) as $row) {
                $row->delete();
            }

            $transaction->refresh();
        }, deleting: true);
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

        return $this->guardBalances([$account], fn () => Transaction::create([
            'user_id' => $account->user_id,
            'account_id' => $account->id,
            'category_id' => $category?->id,
            'type' => $type,
            'amount_cents' => $amount->cents,
            'occurred_on' => $date,
            'nature' => $nature,
            'note' => $note,
        ]));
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
