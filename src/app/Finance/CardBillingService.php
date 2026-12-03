<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\CardBillingRule;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Billing calendar of credit cards. Rules are kept as history: a change
 * applies from the first day of the next month.
 */
class CardBillingService
{
    /** Months checked after the current one when looking for the next payment. */
    private const LOOKAHEAD_MONTHS = 3;

    /**
     * First rule of a new card, effective from the first day of the current month.
     */
    public function createInitialRule(Account $card, int $cutoffDay, int $paymentDueDay, int $alertDaysBefore): CardBillingRule
    {
        $this->ensureCreditCard($card);
        $this->validateDays($cutoffDay, $paymentDueDay, $alertDaysBefore);

        return $card->billingRules()->create([
            'user_id' => $card->user_id,
            'cutoff_day' => $cutoffDay,
            'payment_due_day' => $paymentDueDay,
            'alert_days_before' => $alertDaysBefore,
            'effective_from' => FinanceClock::today()->startOfMonth()->toDateString(),
        ]);
    }

    /**
     * Create, or replace if one is already pending for that date, the rule
     * effective from the first day of next month.
     */
    public function scheduleChange(Account $card, int $cutoffDay, int $paymentDueDay, int $alertDaysBefore): CardBillingRule
    {
        $this->ensureCreditCard($card);
        $this->validateDays($cutoffDay, $paymentDueDay, $alertDaysBefore);

        $effectiveFrom = FinanceClock::today()->startOfMonth()->addMonthNoOverflow()->toDateString();

        return CardBillingRule::updateOrCreate(
            ['account_id' => $card->id, 'effective_from' => $effectiveFrom],
            [
                'user_id' => $card->user_id,
                'cutoff_day' => $cutoffDay,
                'payment_due_day' => $paymentDueDay,
                'alert_days_before' => $alertDaysBefore,
            ],
        );
    }

    /**
     * Rule in force on a date: the one with the greatest effective_from <= date.
     */
    public function ruleOn(Account $card, DateTimeInterface|string $date): ?CardBillingRule
    {
        return $card->billingRules()
            ->whereDate('effective_from', '<=', FinanceClock::toDate($date)->toDateString())
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Scheduled rule not yet in force on $today (effective from a later date), or null.
     */
    public function pendingRule(Account $card, DateTimeInterface|string|null $today = null): ?CardBillingRule
    {
        $today = $today === null ? FinanceClock::today() : FinanceClock::toDate($today);

        return $card->billingRules()
            ->whereDate('effective_from', '>', $today->toDateString())
            ->orderBy('effective_from')
            ->first();
    }

    /**
     * Date from which a change scheduled today would apply: first day of next month.
     */
    public function nextChangeEffectiveFrom(): CarbonImmutable
    {
        return FinanceClock::today()->startOfMonth()->addMonthNoOverflow();
    }

    /**
     * First payment due date on or after $today, using for each month the
     * rule in force on its first day. A due day beyond the month's length is
     * moved to the month's last day. Null when there is no rule.
     */
    public function nextPaymentDue(Account $card, DateTimeInterface|string|null $today = null): ?CarbonImmutable
    {
        $today = $today === null ? FinanceClock::today() : FinanceClock::toDate($today);
        $month = $today->startOfMonth();

        for ($i = 0; $i <= self::LOOKAHEAD_MONTHS; $i++) {
            $rule = $this->ruleOn($card, $month);

            if ($rule !== null) {
                $day = min($rule->payment_due_day, $month->daysInMonth);
                $due = $month->setDay($day);

                if ($due->greaterThanOrEqualTo($today)) {
                    return $due;
                }
            }

            $month = $month->addMonthNoOverflow();
        }

        return null;
    }

    /**
     * Whole days from $today until the next payment due date (0 on the due day).
     */
    public function daysUntilNextPayment(Account $card, DateTimeInterface|string|null $today = null): ?int
    {
        $today = $today === null ? FinanceClock::today() : FinanceClock::toDate($today);
        $due = $this->nextPaymentDue($card, $today);

        return $due === null ? null : (int) $today->diffInDays($due);
    }

    public function validateDays(int $cutoffDay, int $paymentDueDay, int $alertDaysBefore): void
    {
        if ($cutoffDay < 1 || $cutoffDay > 31) {
            throw new FinanceException('El día de corte debe estar entre 1 y 31.');
        }

        if ($paymentDueDay < 1 || $paymentDueDay > 31) {
            throw new FinanceException('El día límite de pago debe estar entre 1 y 31.');
        }

        if ($alertDaysBefore < 0 || $alertDaysBefore > 30) {
            throw new FinanceException('Los días de aviso deben estar entre 0 y 30.');
        }
    }

    private function ensureCreditCard(Account $account): void
    {
        if (! $account->isCreditCard()) {
            throw new FinanceException('El calendario de corte y pago solo aplica a tarjetas de crédito.');
        }
    }
}
