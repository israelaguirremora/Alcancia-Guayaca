<?php

use App\Finance\CardBillingService;

beforeEach(function () {
    $this->billing = app(CardBillingService::class);
});

it('makes the first rule effective from the first day of the current month', function () {
    freezeGuayaquil('2026-11-15 12:00');

    $card = makeCard('Visa', '0', 20, 10, 3);
    $rule = $card->billingRules()->sole();

    expect($rule->effective_from->toDateString())->toBe('2026-11-01')
        ->and($rule->cutoff_day)->toBe(20)
        ->and($rule->payment_due_day)->toBe(10)
        ->and($rule->alert_days_before)->toBe(3);
});

it('applies a change made on November 29 from December 1', function () {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 20, 10);

    freezeGuayaquil('2026-11-29 18:00');
    $rule = $this->billing->scheduleChange($card, 25, 15, 5);

    expect($rule->effective_from->toDateString())->toBe('2026-12-01')
        ->and($this->billing->ruleOn($card, '2026-11-30')->payment_due_day)->toBe(10)
        ->and($this->billing->ruleOn($card, '2026-12-01')->payment_due_day)->toBe(15);
});

it('replaces a pending change with a second change in the same month', function () {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 20, 10);

    $this->billing->scheduleChange($card, 25, 15, 5);
    $this->billing->scheduleChange($card, 28, 18, 7);

    $pending = $this->billing->ruleOn($card, '2026-12-01');

    expect($card->billingRules()->count())->toBe(2)
        ->and($pending->cutoff_day)->toBe(28)
        ->and($pending->payment_due_day)->toBe(18)
        ->and($pending->alert_days_before)->toBe(7);
});

it('returns null when there is no rule', function () {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 20, 10);

    expect($this->billing->ruleOn($card, '2026-10-31'))->toBeNull();
});

it('computes the next payment before, on and after the due day', function () {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 20, 10);

    expect($this->billing->nextPaymentDue($card, '2026-11-05')->toDateString())->toBe('2026-11-10')
        ->and($this->billing->daysUntilNextPayment($card, '2026-11-05'))->toBe(5)
        ->and($this->billing->nextPaymentDue($card, '2026-11-10')->toDateString())->toBe('2026-11-10')
        ->and($this->billing->daysUntilNextPayment($card, '2026-11-10'))->toBe(0)
        ->and($this->billing->nextPaymentDue($card, '2026-11-11')->toDateString())->toBe('2026-12-10')
        ->and($this->billing->daysUntilNextPayment($card, '2026-11-11'))->toBe(29);
});

it('uses today in Guayaquil when no date is given', function () {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 20, 10);

    expect($this->billing->nextPaymentDue($card)->toDateString())->toBe('2026-11-10')
        ->and($this->billing->daysUntilNextPayment($card))->toBe(5);
});

it('moves a day 31 due date to the last day of shorter months', function (string $today, string $expected) {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 25, 31);

    expect($this->billing->nextPaymentDue($card, $today)->toDateString())->toBe($expected);
})->with([
    'november (30 days)' => ['2026-11-15', '2026-11-30'],
    'february' => ['2027-02-10', '2027-02-28'],
    'leap february' => ['2028-02-10', '2028-02-29'],
    'april' => ['2027-04-05', '2027-04-30'],
    'january (31 days)' => ['2027-01-02', '2027-01-31'],
]);

it('uses the rule in force on the first day of each month', function () {
    freezeGuayaquil('2026-11-05 09:00');
    $card = makeCard('Visa', '0', 20, 10);

    freezeGuayaquil('2026-11-20 09:00');
    $this->billing->scheduleChange($card, 5, 25, 5);

    // November's due day (10) has passed; December uses the new rule (25), not the old one (10).
    expect($this->billing->nextPaymentDue($card, '2026-11-20')->toDateString())->toBe('2026-12-25')
        ->and($this->billing->daysUntilNextPayment($card, '2026-11-20'))->toBe(35);
});
