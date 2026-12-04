<?php

namespace App\Finance;

use App\Models\Account;
use App\Ownership\Owner;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * All account mutations. The type cannot change after creation. Among the
 * owner's active accounts the pair (name, type) is unique, ignoring case and
 * surrounding spaces (also enforced by a partial unique index). New accounts
 * belong to the current owner (App\Ownership\Owner).
 */
class AccountService
{
    public const DUPLICATE_NAME_MESSAGE = 'Ya existe una cuenta activa con ese nombre y tipo.';

    /** Partial unique index on (user_id, type, lower(btrim(name))) among active accounts. */
    public const NAME_INDEX = 'accounts_user_type_name_active_unique';

    public function __construct(private CardBillingService $billing) {}

    /**
     * Create an account.
     *
     * For non-card accounts the opening balance is signed, but only a type
     * that allows a negative balance (checking) may start below zero. For a
     * credit card it is the initial debt, stored as a negative balance (a
     * negative debt is a credit in favour, stored as a positive balance); the
     * card never counts as available money and requires its billing calendar.
     */
    public function create(
        string $name,
        AccountType $type,
        Money $openingBalance,
        ?bool $countsAsAvailable = null,
        ?int $cutoffDay = null,
        ?int $paymentDueDay = null,
        ?int $alertDaysBefore = null,
    ): Account {
        $name = $this->cleanName($name);
        $this->ensureUniqueName($name, $type);

        if ($type->isCreditCard()) {
            if ($countsAsAvailable === true) {
                throw new FinanceException('Una tarjeta de crédito nunca cuenta como dinero disponible.');
            }

            if ($cutoffDay === null || $paymentDueDay === null || $alertDaysBefore === null) {
                throw new FinanceException('Una tarjeta de crédito requiere día de corte, día límite de pago y días de aviso.');
            }

            $this->billing->validateDays($cutoffDay, $paymentDueDay, $alertDaysBefore);

            return $this->writeName(function () use ($name, $type, $openingBalance, $cutoffDay, $paymentDueDay, $alertDaysBefore) {
                $account = Account::create([
                    'user_id' => Owner::requireId(),
                    'name' => $name,
                    'type' => $type,
                    'opening_balance_cents' => -$openingBalance->cents,
                    'counts_as_available' => false,
                ]);

                $this->billing->createInitialRule($account, $cutoffDay, $paymentDueDay, $alertDaysBefore);

                return $account;
            });
        }

        if ($cutoffDay !== null || $paymentDueDay !== null || $alertDaysBefore !== null) {
            throw new FinanceException('El día de corte, el día límite de pago y los días de aviso solo aplican a tarjetas de crédito.');
        }

        if ($openingBalance->cents < 0 && ! $type->allowsNegativeBalance()) {
            throw new FinanceException("El saldo inicial de una cuenta de {$type->label()} no puede ser negativo.");
        }

        return $this->writeName(fn () => Account::create([
            'user_id' => Owner::requireId(),
            'name' => $name,
            'type' => $type,
            'opening_balance_cents' => $openingBalance->cents,
            'counts_as_available' => $countsAsAvailable ?? $type->countsAsAvailableByDefault(),
        ]));
    }

    public function rename(Account $account, string $name): Account
    {
        $name = $this->cleanName($name);

        if (! $account->isArchived()) {
            $this->ensureUniqueName($name, $account->type, $account->id);
        }

        $this->writeName(fn () => $account->update(['name' => $name]));

        return $account;
    }

    public function setCountsAsAvailable(Account $account, bool $countsAsAvailable): Account
    {
        if ($account->isCreditCard() && $countsAsAvailable) {
            throw new FinanceException('Una tarjeta de crédito nunca cuenta como dinero disponible.');
        }

        $account->update(['counts_as_available' => $countsAsAvailable]);

        return $account;
    }

    public function archive(Account $account): Account
    {
        if (! $account->isArchived()) {
            $account->update(['archived_at' => now()]);
        }

        return $account;
    }

    public function unarchive(Account $account): Account
    {
        if ($account->isArchived()) {
            $this->ensureUniqueName($account->name, $account->type, $account->id);
            $this->writeName(fn () => $account->update(['archived_at' => null]));
        }

        return $account;
    }

    /**
     * Whether another active account already has this name (case and
     * surrounding spaces ignored) and type.
     */
    public function nameTaken(string $name, AccountType $type, ?int $exceptId = null): bool
    {
        return Account::query()
            ->active()
            ->where('type', $type->value)
            ->whereRaw('lower(trim(name)) = lower(?)', [self::stripEdges($name)])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    private function ensureUniqueName(string $name, AccountType $type, ?int $exceptId = null): void
    {
        if ($this->nameTaken($name, $type, $exceptId)) {
            throw new FinanceException(self::DUPLICATE_NAME_MESSAGE);
        }
    }

    /**
     * Run a write that may hit the unique name index. The pre-check can lose
     * a race with a concurrent insert: the index violation (SQLSTATE 23505)
     * then becomes the same message as the pre-check. The write runs in its
     * own transaction (a savepoint inside an outer one), so the violation
     * does not abort an enclosing transaction.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    private function writeName(Closure $write): mixed
    {
        try {
            return DB::transaction($write);
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), self::NAME_INDEX)) {
                throw new FinanceException(self::DUPLICATE_NAME_MESSAGE);
            }

            throw $exception;
        }
    }

    /**
     * Strip ALL leading and trailing whitespace: ASCII (tab, newline,
     * carriage return, vertical tab, form feed), Unicode spaces and
     * separators (no-break space, em space, ideographic space, line and
     * paragraph separators) and zero-width characters. SQL btrim() only
     * strips plain spaces, so names are stored already stripped: then the
     * index expression lower(btrim(name)) and the pre-check see the same
     * value.
     */
    private static function stripEdges(string $name): string
    {
        return preg_replace('/^[\s\p{Z}\x{85}\x{180E}\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]+|[\s\p{Z}\x{85}\x{180E}\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]+$/u', '', $name) ?? trim($name);
    }

    private function cleanName(string $name): string
    {
        $name = self::stripEdges($name);

        if ($name === '') {
            throw new FinanceException('El nombre de la cuenta es obligatorio.');
        }

        if (mb_strlen($name) > 100) {
            throw new FinanceException('El nombre de la cuenta no puede superar 100 caracteres.');
        }

        return $name;
    }
}
