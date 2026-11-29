<?php

namespace App\Presenters;

use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\CardBillingService;
use App\Finance\FinanceClock;
use App\Finance\Money;
use App\Models\Account;
use App\Models\CardBillingRule;
use App\Support\SpanishDate;
use Illuminate\Support\Collection;

/**
 * Builds the props of the accounts page. Money and dates leave the server
 * already formatted; the frontend only displays them.
 */
class AccountPresenter
{
    public function __construct(
        private BalanceService $balances,
        private CardBillingService $billing,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function index(): array
    {
        /** @var Collection<int, Account> $accounts */
        $accounts = Account::query()->orderBy('name')->orderBy('id')->get();
        $balances = $this->balances->balancesCents($accounts);

        $availableCents = 0;
        $cardDebtCents = 0;

        foreach ($accounts as $account) {
            if ($account->isArchived()) {
                continue;
            }

            if ($account->isCreditCard()) {
                $cardDebtCents += -$balances[$account->id];
            } elseif ($account->counts_as_available) {
                $availableCents += $balances[$account->id];
            }
        }

        return [
            'accounts' => $accounts
                ->map(fn (Account $account) => $this->account($account, $balances[$account->id]))
                ->values()
                ->all(),
            'totals' => [
                'available_cents' => $availableCents,
                'available_formatted' => Money::fromCents($availableCents)->format(),
                'card_debt_cents' => $cardDebtCents,
                'card_debt_formatted' => Money::fromCents($cardDebtCents)->format(),
            ],
            'accountTypes' => array_map(fn (AccountType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
                'is_credit_card' => $type->isCreditCard(),
                'counts_as_available_default' => $type->countsAsAvailableByDefault(),
            ], AccountType::cases()),
            'nextChangeEffectiveLabel' => SpanishDate::long($this->billing->nextChangeEffectiveFrom()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function account(Account $account, int $balanceCents): array
    {
        return [
            'id' => $account->id,
            'name' => $account->name,
            'type' => $account->type->value,
            'type_label' => $account->type->label(),
            'is_credit_card' => $account->isCreditCard(),
            'counts_as_available' => $account->counts_as_available,
            'archived' => $account->isArchived(),
            'balance_cents' => $balanceCents,
            'balance_formatted' => Money::fromCents($balanceCents)->format(),
            'card' => $account->isCreditCard() ? $this->card($account, $balanceCents) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Account $card, int $balanceCents): array
    {
        $debtCents = -$balanceCents;
        $current = $this->billing->ruleOn($card, FinanceClock::today());
        $pending = $this->billing->pendingRule($card);
        $nextPayment = $this->billing->nextPaymentDue($card);

        return [
            'debt_cents' => $debtCents,
            // A negative debt is money in favour: shown as a positive amount with its own label.
            'debt_label' => $debtCents < 0 ? 'Saldo a favor' : 'Deuda',
            'debt_formatted' => Money::fromCents(abs($debtCents))->format(),
            'current_rule' => $current ? $this->rule($current) : null,
            'pending_rule' => $pending ? [
                ...$this->rule($pending),
                'effective_from_label' => SpanishDate::long($pending->effective_from),
            ] : null,
            'next_payment_label' => $nextPayment ? SpanishDate::long($nextPayment) : null,
            'days_until_payment' => $nextPayment ? $this->billing->daysUntilNextPayment($card) : null,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function rule(CardBillingRule $rule): array
    {
        return [
            'cutoff_day' => $rule->cutoff_day,
            'payment_due_day' => $rule->payment_due_day,
            'alert_days_before' => $rule->alert_days_before,
        ];
    }
}
