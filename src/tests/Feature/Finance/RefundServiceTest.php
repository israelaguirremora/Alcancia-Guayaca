<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->movements = app(TransactionService::class);
    $this->bank = makeAccount('Banco', AccountType::Savings, '500');
    $this->food = makeCategory('Comida', CategoryKind::Expense);
    $this->expense = $this->movements->recordExpense($this->bank, $this->food, money('100'), '2026-11-20', Nature::Want, 'Cena');
});

// --- Recording ---

it('records a refund that raises the destination balance without copying category or nature', function () {
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-12-01', 'Devolución parcial');

    expect($refund->type)->toBe(TransactionType::Refund)
        ->and($refund->refund_of_id)->toBe($this->expense->id)
        ->and($refund->category_id)->toBeNull()
        ->and($refund->nature)->toBeNull()
        ->and($refund->transfer_id)->toBeNull()
        ->and($refund->note)->toBe('Devolución parcial')
        ->and(balanceOf($this->bank))->toBe(43000)
        ->and($this->movements->refundableCents($this->expense))->toBe(7000);
});

it('adds partial refunds up to the total and then rejects more', function () {
    $this->movements->recordRefund($this->expense, $this->bank, money('40'), '2026-11-21');
    $this->movements->recordRefund($this->expense, $this->bank, money('60'), '2026-11-22');

    expect($this->movements->refundableCents($this->expense))->toBe(0)
        ->and(balanceOf($this->bank))->toBe(50000)
        ->and(fn () => $this->movements->recordRefund($this->expense, $this->bank, money('0.01'), '2026-11-22'))
        ->toThrow(FinanceException::class, 'El gasto ya fue reembolsado por completo.');
});

it('records a total refund at once', function () {
    $this->movements->recordRefund($this->expense, $this->bank, money('100'), '2026-11-20');

    expect($this->movements->refundableCents($this->expense))->toBe(0)
        ->and(balanceOf($this->bank))->toBe(50000);
});

it('rejects a refund over the refundable remaining amount', function () {
    $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    expect(fn () => $this->movements->recordRefund($this->expense, $this->bank, money('70.01'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'El reembolso supera lo reembolsable (70.00).');
});

it('rejects a zero amount, a future date and a date before the expense', function () {
    expect(fn () => $this->movements->recordRefund($this->expense, $this->bank, money('0'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'El monto debe ser mayor que cero.')
        ->and(fn () => $this->movements->recordRefund($this->expense, $this->bank, money('1'), '2026-12-03'))
        ->toThrow(FinanceException::class, 'No se pueden registrar movimientos con fecha futura.')
        ->and(fn () => $this->movements->recordRefund($this->expense, $this->bank, money('1'), '2026-11-19'))
        ->toThrow(FinanceException::class, 'El reembolso no puede ser anterior al gasto (20 de noviembre de 2026).');

    expect(Transaction::ofType(TransactionType::Refund)->count())->toBe(0);
});

it('only refunds expenses', function () {
    $income = $this->movements->recordIncome($this->bank, null, money('50'), '2026-11-20');
    $transfer = $this->movements->recordTransfer($this->bank, makeAccount('Caja', AccountType::Cash), money('10'), '2026-11-20');
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('10'), '2026-11-20');

    foreach ([$income, $transfer->out, $transfer->in, $refund] as $movement) {
        expect(fn () => $this->movements->recordRefund($movement, $this->bank, money('1'), '2026-11-21'))
            ->toThrow(FinanceException::class, 'Solo se pueden reembolsar gastos.');
    }
});

it('rejects a refund of a soft-deleted expense and to an archived account', function () {
    $other = $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-20', Nature::Want);
    $this->movements->delete($other);
    $archived = app(AccountService::class)->archive(makeAccount('Vieja', AccountType::Cash));

    expect(fn () => $this->movements->recordRefund($other, $this->bank, money('1'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'El gasto seleccionado no existe.')
        ->and(fn () => $this->movements->recordRefund($this->expense, $archived, money('1'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'La cuenta "Vieja" está archivada.');
});

// --- Destinations ---

it('lowers the debt of a card and allows a credit in favour', function () {
    $card = makeCard('Visa');
    $purchase = $this->movements->recordExpense($card, $this->food, money('50'), '2026-11-25', Nature::Want);
    $this->movements->recordTransfer($this->bank, $card, money('50'), '2026-11-28');

    expect(balanceOf($card))->toBe(0);

    $this->movements->recordRefund($purchase, $card, money('50'), '2026-12-01');

    // Debt -50: 50.00 in favour of the user.
    expect(balanceOf($card))->toBe(5000);
});

it('refunds into another account, an investment account included', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $fund = makeAccount('Fondo', AccountType::Investment);

    $this->movements->recordRefund($this->expense, $cash, money('20'), '2026-11-21');
    $this->movements->recordRefund($this->expense, $fund, money('30'), '2026-11-21');

    expect(balanceOf($cash))->toBe(2000)
        ->and(balanceOf($fund))->toBe(3000)
        ->and(balanceOf($this->bank))->toBe(40000);
});

// --- Editing and deleting ---

it('edits amount, date, destination and note but never the expense or the type', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');
    $this->movements->recordRefund($this->expense, $this->bank, money('20'), '2026-11-21');

    // 50 already refunded by the other refund and this one: up to 80 now.
    $this->movements->updateRefund($refund, $cash, money('80'), '2026-11-25', 'Corregido');
    $refund->refresh();

    expect($refund->amount_cents)->toBe(8000)
        ->and($refund->account_id)->toBe($cash->id)
        ->and($refund->occurred_on->toDateString())->toBe('2026-11-25')
        ->and($refund->note)->toBe('Corregido')
        ->and($refund->refund_of_id)->toBe($this->expense->id)
        ->and($refund->type)->toBe(TransactionType::Refund)
        ->and(balanceOf($cash))->toBe(8000)
        ->and(balanceOf($this->bank))->toBe(42000)
        ->and(fn () => $this->movements->updateRefund($refund, $cash, money('80.01'), '2026-11-25'))
        ->toThrow(FinanceException::class, 'El reembolso supera lo reembolsable (80.00).')
        ->and(fn () => $this->movements->updateRefund($refund, $cash, money('10'), '2026-11-19'))
        ->toThrow(FinanceException::class, 'El reembolso no puede ser anterior al gasto (20 de noviembre de 2026).');
});

it('keeps refunds out of the generic update and only edits refunds with updateRefund', function () {
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    expect(fn () => $this->movements->update($refund, $this->bank, null, money('1'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'Un reembolso se edita con la operación de reembolsos.')
        ->and(fn () => $this->movements->updateRefund($this->expense, $this->bank, money('1'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'El movimiento no es un reembolso.');
});

it('deletes a refund softly and makes its amount refundable again', function () {
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('100'), '2026-11-21');

    $this->movements->delete($refund);

    expect($refund->fresh()->trashed())->toBeTrue()
        ->and($this->movements->refundableCents($this->expense))->toBe(10000)
        ->and(balanceOf($this->bank))->toBe(40000);

    // Soft-deleted refunds are ignored: the full amount can be refunded again.
    $this->movements->recordRefund($this->expense, $this->bank, money('100'), '2026-11-22');

    expect(Transaction::ofType(TransactionType::Refund)->count())->toBe(1)
        ->and(Transaction::withTrashed()->where('type', 'refund')->count())->toBe(2);
});

it('guards accounts that cannot go negative when a refund is deleted or edited', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $cash, money('30'), '2026-11-21');
    $this->movements->recordExpense($cash, null, money('30'), '2026-11-22', Nature::Want);

    expect(fn () => $this->movements->delete($refund))
        ->toThrow(FinanceException::class, 'No se puede dar de baja: dejaría «Caja» con saldo negativo.');

    // The rejected delete rolled back, but the model in memory still has deleted_at.
    $refund->refresh();

    expect(fn () => $this->movements->updateRefund($refund, $cash, money('10'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Caja»: saldo actual 0.00. ¿Falta registrar un ingreso?')
        ->and(fn () => $this->movements->updateRefund($refund, $this->bank, money('30'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Caja»: saldo actual 0.00. ¿Falta registrar un ingreso?');

    expect($refund->fresh()->trashed())->toBeFalse()
        ->and(balanceOf($cash))->toBe(0);
});

it('lets checking accounts and cards go below zero when a refund is deleted', function () {
    $checking = makeAccount('Corriente', AccountType::Checking);
    $card = makeCard('Visa');
    $toChecking = $this->movements->recordRefund($this->expense, $checking, money('30'), '2026-11-21');
    $toCard = $this->movements->recordRefund($this->expense, $card, money('30'), '2026-11-21');
    $this->movements->recordExpense($checking, null, money('30'), '2026-11-22', Nature::Want);

    $this->movements->delete($toChecking);
    $this->movements->delete($toCard);

    expect(balanceOf($checking))->toBe(-3000)
        ->and(balanceOf($card))->toBe(0);
});

// --- Expense protections ---

it('rejects deleting an expense with active refunds', function () {
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    expect(fn () => $this->movements->delete($this->expense))
        ->toThrow(FinanceException::class, 'Este gasto tiene reembolsos activos. Da de baja primero los reembolsos.');

    $this->movements->delete($refund);
    $this->movements->delete($this->expense);

    expect($this->expense->fresh()->trashed())->toBeTrue();
});

it('keeps an expense amount at least the refunded total and its date not after its first refund', function () {
    $cash = makeAccount('Caja', AccountType::Cash, '100');
    $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-24');
    $this->movements->recordRefund($this->expense, $this->bank, money('10'), '2026-11-22');

    expect(fn () => $this->movements->update($this->expense, $this->bank, $this->food, money('39.99'), '2026-11-20', Nature::Want))
        ->toThrow(FinanceException::class, 'El monto del gasto no puede ser menor que lo ya reembolsado (40.00).')
        ->and(fn () => $this->movements->update($this->expense, $this->bank, $this->food, money('100'), '2026-11-23', Nature::Want))
        ->toThrow(FinanceException::class, 'La fecha del gasto no puede ser posterior a su primer reembolso (22 de noviembre de 2026).');

    // Same amount as refunded, same day as the first refund, another account,
    // category and nature: allowed.
    $other = makeCategory('Ocio', CategoryKind::Expense);
    $this->movements->update($this->expense, $cash, $other, money('40'), '2026-11-22', Nature::Necessary);

    expect($this->expense->fresh())
        ->amount_cents->toBe(4000)
        ->account_id->toBe($cash->id)
        ->category_id->toBe($other->id)
        ->nature->toBe(Nature::Necessary);
});

// --- Concurrency ---

it('locks the expense row while checking and writing a refund', function () {
    DB::enableQueryLog();

    $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    $queries = collect(DB::getQueryLog())->pluck('query');
    $lock = $queries->search(fn (string $sql) => str_contains($sql, 'from "transactions"') && str_contains($sql, 'for update'));
    $insert = $queries->search(fn (string $sql) => str_starts_with($sql, 'insert into "transactions"'));
    $sum = $queries->search(fn (string $sql) => str_contains($sql, 'sum("amount_cents")') && str_contains($sql, '"refund_of_id"'));

    expect($lock)->not->toBeFalse()
        ->and($sum)->toBeGreaterThan($lock)
        ->and($insert)->toBeGreaterThan($sum);
});

// --- Categories ---

it('does not count refunds among the category movements', function () {
    $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    expect(app(CategoryService::class)->deletionSummary($this->food)['active_movements'])->toBe(1);

    app(CategoryService::class)->delete($this->food, CategoryService::DELETE_UNCATEGORIZE);

    expect(Transaction::ofType(TransactionType::Refund)->sole()->refund_of_id)->toBe($this->expense->id)
        ->and($this->expense->fresh()->category_id)->toBeNull();
});

// --- Isolation ---

it('gives user B the same error for an expense of A as for a missing one', function () {
    $refundA = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');
    $expenseA = $this->expense;

    $this->actingAs(User::factory()->create());
    $bankB = makeAccount('Banco de B', AccountType::Savings, '50');
    $deletedB = $this->movements->recordExpense($bankB, null, money('5'), '2026-11-20', Nature::Want);
    $this->movements->delete($deletedB);

    $missing = fn () => $this->movements->recordRefund($deletedB, $bankB, money('1'), '2026-11-21');

    expect($missing)->toThrow(FinanceException::class, 'El gasto seleccionado no existe.')
        ->and(fn () => $this->movements->recordRefund($expenseA, $bankB, money('1'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'El gasto seleccionado no existe.')
        ->and(fn () => $this->movements->updateRefund($refundA, $bankB, money('1'), '2026-11-21'))
        ->toThrow(FinanceException::class, 'La cuenta seleccionada no existe.');

    expect(Transaction::acrossAllUsers()->where('type', 'refund')->count())->toBe(1)
        ->and(Transaction::acrossAllUsers()->find($refundA->id)->amount_cents)->toBe(3000);
});
