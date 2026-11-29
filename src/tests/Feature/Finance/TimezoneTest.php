<?php

use App\Finance\AccountType;
use App\Finance\CardBillingService;
use App\Finance\FinanceClock;
use App\Finance\FinanceException;
use App\Finance\TransactionService;

beforeEach(function () {
    // 2026-11-30 23:30 in Guayaquil is already 2026-12-01 04:30 UTC.
    freezeGuayaquil('2026-11-30 23:30');
});

it('takes today from America/Guayaquil, not UTC', function () {
    expect(FinanceClock::today()->toDateString())->toBe('2026-11-30');
});

it('treats December 1 as a future date at 23:30 of November 30', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '100');
    $movements = app(TransactionService::class);

    expect($movements->recordExpense($bank, null, money('1'), '2026-11-30')->occurred_on->toDateString())->toBe('2026-11-30');

    expect(fn () => $movements->recordExpense($bank, null, money('1'), '2026-12-01'))
        ->toThrow(FinanceException::class, 'fecha futura');
});

it('schedules card changes from the next Guayaquil month', function () {
    $card = makeCard('Visa', '0', 20, 10);

    expect($card->billingRules()->sole()->effective_from->toDateString())->toBe('2026-11-01')
        ->and(app(CardBillingService::class)->scheduleChange($card, 21, 11, 5)->effective_from->toDateString())->toBe('2026-12-01');
});
