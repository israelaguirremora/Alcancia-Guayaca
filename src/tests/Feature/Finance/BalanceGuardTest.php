<?php

use App\Finance\AccountType;
use App\Finance\FinanceException;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Models\Transaction;
use App\Models\User;

beforeEach(function () {
    freezeGuayaquil('2026-11-15 12:00');
    $this->movements = app(TransactionService::class);
});

it('knows which account types allow a negative balance', function (AccountType $type, bool $allows) {
    expect($type->allowsNegativeBalance())->toBe($allows);
})->with([
    [AccountType::Checking, true],
    [AccountType::Cash, false],
    [AccountType::Savings, false],
    [AccountType::Investment, false],
    [AccountType::Other, false],
    [AccountType::CreditCard, false],
]);

it('rejects an expense that leaves a non-overdraft account below zero', function (AccountType $type) {
    $account = makeAccount('Cuenta', $type, '10');

    expect(fn () => $this->movements->recordExpense($account, null, money('10.01'), '2026-11-15', Nature::Want))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Cuenta»: saldo actual 10.00. ¿Falta registrar un ingreso?');

    expect(Transaction::count())->toBe(0);
})->with([AccountType::Cash, AccountType::Savings, AccountType::Investment, AccountType::Other]);

it('allows an expense that leaves the balance exactly at zero', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash, '10');

    $this->movements->recordExpense($cash, null, money('10'), '2026-11-15', Nature::Want);

    expect(balanceOf($cash))->toBe(0);
});

it('allows an overdraft on a checking account', function () {
    $checking = makeAccount('Corriente', AccountType::Checking, '10');
    $cash = makeAccount('Efectivo', AccountType::Cash);

    $this->movements->recordExpense($checking, null, money('25'), '2026-11-15', Nature::Want);
    $this->movements->recordTransfer($checking, $cash, money('5'), '2026-11-15');

    expect(balanceOf($checking))->toBe(-2000);
});

it('has no limit on credit cards', function () {
    $card = makeCard('Visa');

    $this->movements->recordExpense($card, null, money('99999'), '2026-11-15', Nature::Want);

    expect(balanceOf($card))->toBe(-9999900);
});

it('rejects a transfer that leaves the source account below zero', function () {
    $savings = makeAccount('Ahorros', AccountType::Savings, '50');
    $card = makeCard('Visa', '80');

    expect(fn () => $this->movements->recordTransfer($savings, $card, money('80'), '2026-11-15'))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Ahorros»: saldo actual 50.00.');

    expect(Transaction::count())->toBe(0);
});

it('compares against today\'s balance, not the balance on the movement date', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash, '0');
    $this->movements->recordIncome($cash, null, money('30'), '2026-11-14');

    // On 2026-11-01 the account had nothing, but today it has 30.
    $this->movements->recordExpense($cash, null, money('30'), '2026-11-01', Nature::Want);

    expect(balanceOf($cash))->toBe(0);
});

it('rejects editing an expense to a larger amount or to an account without funds', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash, '20');
    $savings = makeAccount('Ahorros', AccountType::Savings, '5');
    $expense = $this->movements->recordExpense($cash, null, money('15'), '2026-11-10', Nature::Want);

    expect(fn () => $this->movements->update($expense, $cash, null, money('20.01'), '2026-11-10', Nature::Want))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Efectivo»');

    expect(fn () => $this->movements->update($expense, $savings, null, money('15'), '2026-11-10', Nature::Want))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Ahorros»: saldo actual 5.00.');

    $this->movements->update($expense, $cash, null, money('20'), '2026-11-12', Nature::Want);

    expect($expense->fresh()->amount_cents)->toBe(2000)
        ->and(balanceOf($cash))->toBe(0);
});

it('rejects editing a transfer that empties the source account', function () {
    $savings = makeAccount('Ahorros', AccountType::Savings, '100');
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $transfer = $this->movements->recordTransfer($savings, $cash, money('40'), '2026-11-10');

    expect(fn () => $this->movements->updateTransfer($transfer->out, $savings, $cash, money('100.01'), '2026-11-10'))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Ahorros»');

    expect(balanceOf($savings))->toBe(6000);
});

it('rejects editing a transfer when its destination already spent the money', function () {
    $savings = makeAccount('Ahorros', AccountType::Savings, '100');
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $other = makeAccount('Billetera', AccountType::Cash);
    $transfer = $this->movements->recordTransfer($savings, $cash, money('40'), '2026-11-10');
    $this->movements->recordExpense($cash, null, money('30'), '2026-11-11', Nature::Want);

    expect(fn () => $this->movements->updateTransfer($transfer->out, $savings, $other, money('40'), '2026-11-10'))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Efectivo»');
});

it('rejects deleting an income or an incoming transfer that was already spent', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $savings = makeAccount('Ahorros', AccountType::Savings, '100');
    $income = $this->movements->recordIncome($cash, null, money('20'), '2026-11-10');
    $transfer = $this->movements->recordTransfer($savings, $cash, money('10'), '2026-11-10');
    $this->movements->recordExpense($cash, null, money('25'), '2026-11-11', Nature::Want);

    expect(fn () => $this->movements->delete($income))
        ->toThrow(FinanceException::class, 'No se puede dar de baja: dejaría «Efectivo» con saldo negativo.');

    expect(fn () => $this->movements->delete($transfer->out))
        ->toThrow(FinanceException::class, 'No se puede dar de baja: dejaría «Efectivo» con saldo negativo.');

    expect(Transaction::count())->toBe(4);
});

it('restores the model in memory when a delete is rejected', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $savings = makeAccount('Ahorros', AccountType::Savings, '100');
    $income = $this->movements->recordIncome($cash, null, money('20'), '2026-11-10');
    $transfer = $this->movements->recordTransfer($savings, $cash, money('10'), '2026-11-10');
    $expense = $this->movements->recordExpense($savings, null, money('40'), '2026-11-10', Nature::Want);
    $this->movements->recordRefund($expense, $savings, money('5'), '2026-11-11');
    $this->movements->recordExpense($cash, null, money('25'), '2026-11-11', Nature::Want);

    foreach ([$income, $transfer->out, $expense] as $movement) {
        expect(fn () => $this->movements->delete($movement))->toThrow(FinanceException::class);

        expect($movement->trashed())->toBeFalse()
            ->and($movement->deleted_at)->toBeNull()
            ->and($movement->isDirty())->toBeFalse();
    }

    // The same instance can be used again without refresh().
    $this->movements->recordIncome($cash, null, money('30'), '2026-11-12');
    $this->movements->delete($income);

    expect($income->trashed())->toBeTrue()
        ->and($income->fresh()->trashed())->toBeTrue();
});

it('allows deleting an expense or an income on a checking account', function () {
    $checking = makeAccount('Corriente', AccountType::Checking);
    $income = $this->movements->recordIncome($checking, null, money('20'), '2026-11-10');
    $this->movements->recordExpense($checking, null, money('20'), '2026-11-11', Nature::Want);

    $this->movements->delete($income);

    expect(balanceOf($checking))->toBe(-2000);
});

it('allows what does not worsen an already negative account and rejects what does', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash, '50');
    $expense = $this->movements->recordExpense($cash, null, money('30'), '2026-11-10', Nature::Want);
    // Test setup only: an account that is already negative (e.g. data from before this rule).
    $cash->update(['opening_balance_cents' => -1000]);

    $this->movements->recordIncome($cash, null, money('5'), '2026-11-12');
    $this->movements->update($expense, $cash, null, money('30'), '2026-11-10', Nature::Necessary, 'Solo la nota');
    $this->movements->update($expense, $cash, null, money('25'), '2026-11-10', Nature::Necessary);

    expect(balanceOf($cash))->toBe(-3000);

    expect(fn () => $this->movements->recordExpense($cash, null, money('0.01'), '2026-11-15', Nature::Want))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Efectivo»: saldo actual -30.00.');

    expect(fn () => $this->movements->update($expense, $cash, null, money('26'), '2026-11-10', Nature::Necessary))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Efectivo»');
});

it('shows the balance error as a general form error', function () {
    $this->actingAs(User::factory()->create());
    $cash = makeAccount('Efectivo', AccountType::Cash, '1');

    $this->post(route('movements.store'), [
        'type' => 'expense',
        'amount' => '2',
        'account_id' => $cash->id,
        'nature' => 'want',
        'occurred_on' => '2026-11-15',
    ])->assertSessionHasErrors(['form' => 'Saldo insuficiente en «Efectivo»: saldo actual 1.00. ¿Falta registrar un ingreso?']);
});
