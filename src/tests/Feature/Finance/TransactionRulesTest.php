<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Models\Transaction;
use Illuminate\Database\QueryException;

beforeEach(function () {
    freezeGuayaquil('2026-11-15 12:00');
    $this->movements = app(TransactionService::class);
    $this->bank = makeAccount('Banco', AccountType::Savings, '1000');
});

it('rejects a transfer from a credit card', function () {
    $card = makeCard();

    expect(fn () => $this->movements->recordTransfer($card, $this->bank, money('10'), '2026-11-15'))
        ->toThrow(FinanceException::class, 'desde una tarjeta');
});

it('rejects a transfer to the same account', function () {
    expect(fn () => $this->movements->recordTransfer($this->bank, $this->bank, money('10'), '2026-11-15'))
        ->toThrow(FinanceException::class, 'distintas');
});

it('soft deletes both rows when deleting a transfer', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $transfer = $this->movements->recordTransfer($this->bank, $cash, money('50'), '2026-11-10');

    $this->movements->delete($transfer->in);

    expect(Transaction::where('transfer_id', $transfer->id)->count())->toBe(0)
        ->and(Transaction::withTrashed()->where('transfer_id', $transfer->id)->count())->toBe(2)
        ->and(balanceOf($this->bank))->toBe(100000)
        ->and(balanceOf($cash))->toBe(0);
});

it('updates both rows when editing a transfer', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $wallet = makeAccount('Billetera', AccountType::Cash);
    $transfer = $this->movements->recordTransfer($this->bank, $cash, money('50'), '2026-11-10');

    $updated = $this->movements->updateTransfer($transfer->out, $this->bank, $wallet, money('70'), '2026-11-12', 'Ajuste');

    $rows = Transaction::where('transfer_id', $transfer->id)->get()->keyBy(fn ($row) => $row->type->value);

    expect($updated->id)->toBe($transfer->id)
        ->and($rows)->toHaveCount(2)
        ->and($rows['transfer_out']->account_id)->toBe($this->bank->id)
        ->and($rows['transfer_in']->account_id)->toBe($wallet->id)
        ->and($rows['transfer_out']->amount_cents)->toBe(7000)
        ->and($rows['transfer_in']->amount_cents)->toBe(7000)
        ->and($rows['transfer_in']->occurred_on->toDateString())->toBe('2026-11-12')
        ->and($rows['transfer_in']->note)->toBe('Ajuste')
        ->and(balanceOf($cash))->toBe(0)
        ->and(balanceOf($wallet))->toBe(7000);
});

it('rejects a future date and accepts today', function () {
    expect(fn () => $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-16'))
        ->toThrow(FinanceException::class, 'fecha futura');

    expect($this->movements->recordExpense($this->bank, null, money('5'), '2026-11-15')->exists)->toBeTrue();
});

it('rejects zero and negative amounts', function (int $cents) {
    expect(fn () => $this->movements->recordExpense($this->bank, null, Money::fromCents($cents), '2026-11-15'))
        ->toThrow(FinanceException::class, 'mayor que cero');
})->with([0, -100]);

it('rejects movements on an archived account', function () {
    app(AccountService::class)->archive($this->bank);

    expect(fn () => $this->movements->recordIncome($this->bank, null, money('5'), '2026-11-15'))
        ->toThrow(FinanceException::class, 'archivada');
});

it('rejects a category whose kind does not match the movement', function () {
    $salary = makeCategory('Sueldo', CategoryKind::Income);

    expect(fn () => $this->movements->recordExpense($this->bank, $salary, money('5'), '2026-11-15'))
        ->toThrow(FinanceException::class, 'no corresponde');
});

it('rejects a nature on an income', function () {
    $income = $this->movements->recordIncome($this->bank, null, money('5'), '2026-11-15');

    expect(fn () => $this->movements->update($income, $this->bank, null, money('5'), '2026-11-15', Nature::Want))
        ->toThrow(FinanceException::class, 'solo aplica a gastos');
});

it('rejects a nature on a transfer', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $transfer = $this->movements->recordTransfer($this->bank, $cash, money('5'), '2026-11-15');

    // The service API has no nature for transfers; editing through update() is refused...
    expect(fn () => $this->movements->update($transfer->out, $this->bank, null, money('5'), '2026-11-15', Nature::Want))
        ->toThrow(FinanceException::class);

    // ...and the database refuses it too.
    expect(fn () => Transaction::whereKey($transfer->out->id)->update(['nature' => Nature::Want->value]))
        ->toThrow(QueryException::class, 'transactions_nature_only_expense_check');
});

it('does not modify a soft deleted movement', function () {
    $expense = $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-15');
    $this->movements->delete($expense);

    expect(fn () => $this->movements->update($expense, $this->bank, null, money('9'), '2026-11-15'))
        ->toThrow(FinanceException::class, 'ya fue eliminado');
});

it('never changes the type of a movement on update', function () {
    $expense = $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-15');

    $this->movements->update($expense, $this->bank, null, money('8'), '2026-11-14', Nature::Unforeseen, 'Nota');

    expect($expense->fresh()->type)->toBe(TransactionType::Expense)
        ->and($expense->fresh()->amount_cents)->toBe(800);
});
