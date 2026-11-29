<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Transaction;

/**
 * Balances are always computed, never stored:
 * opening balance + signed sum of non-deleted movements.
 */
class BalanceService
{
    public function balanceCents(Account $account): int
    {
        return $this->balancesCents([$account])[$account->id];
    }

    /**
     * Balances of several accounts with a single aggregate query.
     *
     * @param  iterable<Account>  $accounts
     * @return array<int, int> balance in cents keyed by account id
     */
    public function balancesCents(iterable $accounts): array
    {
        $balances = [];

        foreach ($accounts as $account) {
            $balances[$account->id] = $account->opening_balance_cents;
        }

        if ($balances === []) {
            return [];
        }

        $positive = implode(', ', array_map(
            fn (TransactionType $type) => "'{$type->value}'",
            array_filter(TransactionType::cases(), fn (TransactionType $type) => $type->sign() > 0),
        ));

        // Soft-deleted rows are excluded by the SoftDeletes global scope.
        $sums = Transaction::query()
            ->whereIn('account_id', array_keys($balances))
            ->groupBy('account_id')
            ->selectRaw("account_id, SUM(CASE WHEN type IN ({$positive}) THEN amount_cents ELSE -amount_cents END) AS total")
            ->pluck('total', 'account_id');

        foreach ($sums as $accountId => $total) {
            $balances[$accountId] += (int) $total;
        }

        return $balances;
    }

    /**
     * Debt of a credit card: the negative of its balance (negative debt = credit in favour).
     */
    public function debtCents(Account $card): int
    {
        if (! $card->isCreditCard()) {
            throw new FinanceException('La deuda solo aplica a tarjetas de crédito.');
        }

        return -$this->balanceCents($card);
    }
}
