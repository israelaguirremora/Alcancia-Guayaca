<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Models\Account;

beforeEach(function () {
    freezeGuayaquil('2026-11-15 12:00');
    ensureOwner();
});

it('stores a card opening debt as a negative balance and reports it as debt', function () {
    $card = makeCard('Visa', '350.40');

    expect($card->opening_balance_cents)->toBe(-35040)
        ->and($card->counts_as_available)->toBeFalse()
        ->and(app(BalanceService::class)->debtCents($card))->toBe(35040);
});

it('uses the type default for counts_as_available', function () {
    expect(makeAccount('Efectivo', AccountType::Cash)->counts_as_available)->toBeTrue()
        ->and(makeAccount('Fondo', AccountType::Investment)->counts_as_available)->toBeFalse();
});

it('never lets a card count as available money', function () {
    $card = makeCard();

    expect(fn () => app(AccountService::class)->setCountsAsAvailable($card, true))
        ->toThrow(FinanceException::class);
});

it('requires the billing calendar for a card', function () {
    expect(fn () => app(AccountService::class)->create('Visa', AccountType::CreditCard, Money::parse('0')))
        ->toThrow(FinanceException::class, 'requiere día de corte');
});

it('rejects changing the account type', function () {
    $account = makeAccount('Banco', AccountType::Savings);

    expect(fn () => $account->update(['type' => AccountType::Checking]))
        ->toThrow(FinanceException::class, 'no se puede cambiar');

    expect($account->fresh()->type)->toBe(AccountType::Savings);
});

it('rejects a negative opening balance on types without overdraft', function (AccountType $type) {
    expect(fn () => makeAccount('Cuenta', $type, '-0.01'))
        ->toThrow(FinanceException::class, "El saldo inicial de una cuenta de {$type->label()} no puede ser negativo.");

    expect(Account::count())->toBe(0);
})->with([AccountType::Cash, AccountType::Savings, AccountType::Investment, AccountType::Other]);

it('allows a negative opening balance on a checking account', function () {
    expect(makeAccount('Corriente', AccountType::Checking, '-12.30')->opening_balance_cents)->toBe(-1230);
});

it('allows a zero opening balance on every type without overdraft', function (AccountType $type) {
    expect(makeAccount('Cuenta', $type, '0')->opening_balance_cents)->toBe(0);
})->with([AccountType::Cash, AccountType::Savings, AccountType::Investment, AccountType::Other]);

it('stores an initial credit in favour of a card as a positive balance', function () {
    $card = app(AccountService::class)->create('Visa', AccountType::CreditCard, Money::fromCents(-4500), null, 20, 10, 5);

    expect($card->opening_balance_cents)->toBe(4500)
        ->and(app(BalanceService::class)->debtCents($card))->toBe(-4500);
});
