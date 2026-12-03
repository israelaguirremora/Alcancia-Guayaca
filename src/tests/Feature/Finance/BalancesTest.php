<?php

use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\CategoryKind;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    freezeGuayaquil('2026-11-15 12:00');
    $this->movements = app(TransactionService::class);
});

it('adds incomes and subtracts expenses from the account balance', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '100');
    $salary = makeCategory('Sueldo', CategoryKind::Income);
    $food = makeCategory('Alimentación', CategoryKind::Expense);

    $this->movements->recordIncome($bank, $salary, money('50'), '2026-11-10');
    $this->movements->recordExpense($bank, $food, money('30.25'), '2026-11-11', Nature::Necessary);

    expect(balanceOf($bank))->toBe(11975);
});

it('keeps the total money unchanged on a transfer between accounts', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    $cash = makeAccount('Efectivo', AccountType::Cash, '20');
    $totalBefore = balanceOf($bank) + balanceOf($cash);

    $this->movements->recordTransfer($bank, $cash, money('80'), '2026-11-14');

    expect(balanceOf($bank))->toBe(42000)
        ->and(balanceOf($cash))->toBe(10000)
        ->and(balanceOf($bank) + balanceOf($cash))->toBe($totalBefore);
});

it('raises the card debt on a purchase without moving any bank account', function () {
    $bank = makeAccount('Banco', AccountType::Checking, '1000');
    $card = makeCard('Visa', '200');
    $food = makeCategory('Alimentación', CategoryKind::Expense);

    $this->movements->recordExpense($card, $food, money('45.50'), '2026-11-12', Nature::Want);

    expect(app(BalanceService::class)->debtCents($card))->toBe(24550)
        ->and(balanceOf($bank))->toBe(100000);
});

it('lowers the card debt on a payment, which is not an expense', function () {
    $bank = makeAccount('Banco', AccountType::Checking, '1000');
    $card = makeCard('Visa', '300');

    $this->movements->recordTransfer($bank, $card, money('120'), '2026-11-13');

    expect(app(BalanceService::class)->debtCents($card))->toBe(18000)
        ->and(balanceOf($bank))->toBe(88000)
        ->and(Transaction::ofType(TransactionType::Expense)->count())->toBe(0);
});

it('allows overpaying a card, leaving a negative debt', function () {
    $bank = makeAccount('Banco', AccountType::Checking, '1000');
    $card = makeCard('Visa', '100');

    $this->movements->recordTransfer($bank, $card, money('150'), '2026-11-13');

    expect(app(BalanceService::class)->debtCents($card))->toBe(-5000);
});

it('lowers the card debt on a refund', function () {
    $card = makeCard('Visa', '100');
    $refunds = makeCategory('Reembolsos', CategoryKind::Income);

    $this->movements->recordIncome($card, $refunds, money('25'), '2026-11-14');

    expect(app(BalanceService::class)->debtCents($card))->toBe(7500);
});

it('excludes soft deleted movements from the balance', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '100');
    $expense = $this->movements->recordExpense($bank, null, money('40'), '2026-11-10');

    $this->movements->delete($expense);

    expect($expense->trashed())->toBeTrue()
        ->and(balanceOf($bank))->toBe(10000);
});

it('computes many balances with a single query', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '100');
    $cash = makeAccount('Efectivo', AccountType::Cash, '10');
    $card = makeCard('Visa', '50');
    $empty = makeAccount('Vacía', AccountType::Checking, '-5');
    $this->movements->recordTransfer($bank, $cash, money('30'), '2026-11-10');
    $this->movements->recordExpense($card, null, money('20'), '2026-11-11');

    DB::enableQueryLog();
    $balances = app(BalanceService::class)->balancesCents([$bank, $cash, $card, $empty]);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(1)
        ->and($balances)->toBe([
            $bank->id => 7000,
            $cash->id => 4000,
            $card->id => -7000,
            $empty->id => -500,
        ]);
});
