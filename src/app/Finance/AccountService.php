<?php

namespace App\Finance;

use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * All account mutations. The type cannot change after creation.
 */
class AccountService
{
    public function __construct(private CardBillingService $billing) {}

    /**
     * Create an account.
     *
     * For non-card accounts the opening balance is signed. For a credit card
     * it is the initial debt (>= 0), stored as a negative balance; the card
     * never counts as available money and requires its billing calendar.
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

        if ($type->isCreditCard()) {
            if ($openingBalance->cents < 0) {
                throw new FinanceException('La deuda inicial de una tarjeta no puede ser negativa.');
            }

            if ($countsAsAvailable === true) {
                throw new FinanceException('Una tarjeta de crédito nunca cuenta como dinero disponible.');
            }

            if ($cutoffDay === null || $paymentDueDay === null || $alertDaysBefore === null) {
                throw new FinanceException('Una tarjeta de crédito requiere día de corte, día límite de pago y días de aviso.');
            }

            $this->billing->validateDays($cutoffDay, $paymentDueDay, $alertDaysBefore);

            return DB::transaction(function () use ($name, $type, $openingBalance, $cutoffDay, $paymentDueDay, $alertDaysBefore) {
                $account = Account::create([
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

        return Account::create([
            'name' => $name,
            'type' => $type,
            'opening_balance_cents' => $openingBalance->cents,
            'counts_as_available' => $countsAsAvailable ?? $type->countsAsAvailableByDefault(),
        ]);
    }

    public function rename(Account $account, string $name): Account
    {
        $account->update(['name' => $this->cleanName($name)]);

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
            $account->update(['archived_at' => null]);
        }

        return $account;
    }

    private function cleanName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw new FinanceException('El nombre de la cuenta es obligatorio.');
        }

        if (mb_strlen($name) > 100) {
            throw new FinanceException('El nombre de la cuenta no puede superar 100 caracteres.');
        }

        return $name;
    }
}
