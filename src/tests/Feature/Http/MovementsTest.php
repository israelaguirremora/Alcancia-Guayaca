<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeGuayaquil('2026-11-29 10:00');
    $this->movements = app(TransactionService::class);
});

function signInForMovements(): void
{
    test()->actingAs(User::factory()->create());
}

describe('listing', function () {
    beforeEach(fn () => signInForMovements());

    it('lists the current month by default, newest first, without deleted movements', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $food = makeCategory('Comida', CategoryKind::Expense);

        $old = $this->movements->recordExpense($bank, $food, money('5'), '2026-11-02', Nature::Necessary);
        $new = $this->movements->recordExpense($bank, null, money('7.5'), '2026-11-20', null, 'Taxi');
        $this->movements->recordExpense($bank, null, money('9'), '2026-10-31', Nature::Want);
        $deleted = $this->movements->recordExpense($bank, null, money('1'), '2026-11-10', Nature::Want);
        $this->movements->delete($deleted);

        $this->get(route('movements.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('movements/index')
                ->where('month.value', '2026-11')
                ->where('month.next', null)
                ->where('month.previous', '2026-10')
                ->has('movements', 2)
                ->where('movements.0.id', $new->id)
                ->where('movements.0.amount_display', '-7.50')
                ->where('movements.0.nature_label', 'Sin clasificar')
                ->where('movements.0.note', 'Taxi')
                ->where('movements.1.id', $old->id)
                ->where('movements.1.category_label', 'Comida')
                ->where('movements.1.nature_label', 'Necesario'));
    });

    it('filters by month and refuses future months', function () {
        $bank = makeAccount('Banco');
        $october = $this->movements->recordIncome($bank, null, money('100'), '2026-10-31');
        $this->movements->recordIncome($bank, null, money('50'), '2026-11-01');

        $this->get(route('movements.index', ['mes' => '2026-10']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('month.value', '2026-10')
                ->where('month.next', '2026-11')
                ->has('movements', 1)
                ->where('movements.0.id', $october->id)
                ->where('movements.0.amount_display', '+100.00'));

        $this->get(route('movements.index', ['mes' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page->where('month.value', '2026-11'));
    });

    it('filters by account and offers archived accounts that have movements', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $cash = makeAccount('Efectivo', AccountType::Cash, '100');
        $old = makeAccount('Antigua', AccountType::Savings, '100');
        makeAccount('Vacía archivada');

        $this->movements->recordExpense($bank, null, money('5'), '2026-11-02', Nature::Want);
        $fromOld = $this->movements->recordExpense($old, null, money('3'), '2026-11-03', Nature::Want);
        $this->movements->recordExpense($cash, null, money('2'), '2026-11-04', Nature::Want);

        $accounts = app(AccountService::class);
        $accounts->archive($old);
        $accounts->archive(Account::where('name', 'Vacía archivada')->sole());

        $this->get(route('movements.index', ['cuenta' => $old->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.account_id', $old->id)
                ->has('movements', 1)
                ->where('movements.0.id', $fromOld->id)
                ->where('accountOptions', [
                    ['id' => $old->id, 'label' => 'Antigua (archivada)'],
                    ['id' => $bank->id, 'label' => 'Banco'],
                    ['id' => $cash->id, 'label' => 'Efectivo'],
                ]));
    });

    it('shows a transfer as a single row, also when filtering by either account', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $cash = makeAccount('Efectivo', AccountType::Cash);
        $transfer = $this->movements->recordTransfer($bank, $cash, money('40'), '2026-11-05');

        foreach ([null, $bank->id, $cash->id] as $filter) {
            $this->get(route('movements.index', array_filter(['cuenta' => $filter])))
                ->assertInertia(fn (Assert $page) => $page
                    ->has('movements', 1)
                    ->where('movements.0.id', $transfer->out->id)
                    ->where('movements.0.kind', 'transfer')
                    ->where('movements.0.account_label', 'Banco → Efectivo')
                    ->where('movements.0.amount_display', '40.00')
                    ->where('movements.0.edit.from_account_id', $bank->id)
                    ->where('movements.0.edit.to_account_id', $cash->id));
        }
    });

    it('shares the movement form data with balances and the server date', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '1234.5');
        makeCard('Visa', '20');
        $archived = makeAccount('Archivada');
        app(AccountService::class)->archive($archived);
        $home = makeCategory('Hogar', CategoryKind::Expense);
        app(CategoryService::class)->create('Luz', CategoryKind::Expense, $home);
        makeCategory('Sueldo', CategoryKind::Income);

        $this->get(route('movements.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('movementForm.today', '2026-11-29')
                ->has('movementForm.accounts', 2)
                ->where('movementForm.accounts.0.name', 'Banco')
                ->where('movementForm.accounts.0.balance_formatted', 'Saldo 1,234.50')
                ->where('movementForm.accounts.1.type_label', 'Tarjeta')
                ->where('movementForm.accounts.1.balance_formatted', 'Deuda 20.00')
                ->where('movementForm.categories.expense.0.name', 'Hogar')
                ->where('movementForm.categories.expense.0.children.0.name', 'Luz')
                ->has('movementForm.categories.income', 1)
                ->has('movementForm.natures', 3));
    });
});

describe('store', function () {
    beforeEach(fn () => signInForMovements());

    it('records an expense paid from an account', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $food = makeCategory('Comida', CategoryKind::Expense);

        $this->from(route('movements.index'))->post(route('movements.store'), [
            'type' => 'expense',
            'amount' => '12,5',
            'account_id' => $bank->id,
            'category_id' => $food->id,
            'nature' => 'necessary',
            'occurred_on' => '2026-11-29',
            'note' => 'Almuerzo',
        ])->assertRedirect(route('movements.index'))->assertSessionHasNoErrors();

        $expense = Transaction::sole();

        expect($expense->type)->toBe(TransactionType::Expense)
            ->and($expense->amount_cents)->toBe(1250)
            ->and($expense->nature)->toBe(Nature::Necessary)
            ->and($expense->note)->toBe('Almuerzo')
            ->and(balanceOf($bank))->toBe(8750);
    });

    it('records a card purchase as an expense that raises the debt and moves no account', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $card = makeCard('Visa', '10');

        $this->post(route('movements.store'), [
            'type' => 'expense',
            'amount' => '30',
            'account_id' => $card->id,
            'nature' => 'want',
            'occurred_on' => '2026-11-15',
        ])->assertSessionHasNoErrors();

        expect(balanceOf($card))->toBe(-4000)
            ->and(balanceOf($bank))->toBe(10000);
    });

    it('records an income', function () {
        $bank = makeAccount('Banco');
        $salary = makeCategory('Sueldo', CategoryKind::Income);

        $this->post(route('movements.store'), [
            'type' => 'income',
            'amount' => '1500',
            'account_id' => $bank->id,
            'category_id' => $salary->id,
            'occurred_on' => '2026-11-28',
        ])->assertSessionHasNoErrors();

        expect(Transaction::sole()->type)->toBe(TransactionType::Income)
            ->and(balanceOf($bank))->toBe(150000);
    });

    it('records a transfer between accounts', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $cash = makeAccount('Efectivo', AccountType::Cash);

        $this->post(route('movements.store'), [
            'type' => 'transfer',
            'amount' => '25',
            'from_account_id' => $bank->id,
            'to_account_id' => $cash->id,
            'occurred_on' => '2026-11-29',
        ])->assertSessionHasNoErrors();

        expect(Transaction::count())->toBe(2)
            ->and(balanceOf($bank))->toBe(7500)
            ->and(balanceOf($cash))->toBe(2500);
    });

    it('pays a card with a transfer that lowers the debt and is not an expense', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $card = makeCard('Visa', '60');

        $this->post(route('movements.store'), [
            'type' => 'transfer',
            'amount' => '60',
            'from_account_id' => $bank->id,
            'to_account_id' => $card->id,
            'occurred_on' => '2026-11-29',
        ])->assertSessionHasNoErrors();

        expect(balanceOf($card))->toBe(0)
            ->and(balanceOf($bank))->toBe(4000)
            ->and(Transaction::where('type', TransactionType::Expense->value)->count())->toBe(0);
    });

    it('rejects invalid movements with a Spanish message', function (array $payload, string $field, string $message) {
        $bank = makeAccount('Banco');
        $cash = makeAccount('Efectivo', AccountType::Cash);
        $card = makeCard('Visa');
        $archived = makeAccount('Vieja');
        app(AccountService::class)->archive($archived);
        $salary = makeCategory('Sueldo', CategoryKind::Income);

        // Dataset placeholders (model names) are replaced by their ids.
        $models = compact('bank', 'cash', 'card', 'archived', 'salary');
        $data = array_map(fn ($value) => is_string($value) && isset($models[$value]) ? $models[$value]->id : $value, $payload);

        $this->post(route('movements.store'), $data)->assertSessionHasErrors([$field => $message]);

        expect(Transaction::count())->toBe(0);
    })->with([
        'future date' => [
            ['type' => 'expense', 'amount' => '5', 'account_id' => 'bank', 'nature' => 'want', 'occurred_on' => '2026-11-30'],
            'occurred_on', 'No se pueden registrar movimientos con fecha futura.',
        ],
        'invalid amount' => [
            ['type' => 'expense', 'amount' => '1,234.56', 'account_id' => 'bank', 'nature' => 'want', 'occurred_on' => '2026-11-29'],
            'amount', 'Monto inválido: "1,234.56". Usa solo números, con punto o coma para hasta 2 decimales y sin separador de miles (por ejemplo 1234.56).',
        ],
        'zero amount' => [
            ['type' => 'expense', 'amount' => '0', 'account_id' => 'bank', 'nature' => 'want', 'occurred_on' => '2026-11-29'],
            'amount', 'El monto debe ser mayor que cero.',
        ],
        'same source and destination' => [
            ['type' => 'transfer', 'amount' => '5', 'from_account_id' => 'bank', 'to_account_id' => 'bank', 'occurred_on' => '2026-11-29'],
            'to_account_id', 'La cuenta de origen y la de destino deben ser distintas.',
        ],
        'transfer from a card' => [
            ['type' => 'transfer', 'amount' => '5', 'from_account_id' => 'card', 'to_account_id' => 'bank', 'occurred_on' => '2026-11-29'],
            'from_account_id', 'No se permiten transferencias desde una tarjeta de crédito.',
        ],
        'income to a card' => [
            ['type' => 'income', 'amount' => '5', 'account_id' => 'card', 'occurred_on' => '2026-11-29'],
            'account_id', 'Un ingreso se deposita en una cuenta, no en una tarjeta de crédito.',
        ],
        'expense without nature' => [
            ['type' => 'expense', 'amount' => '5', 'account_id' => 'bank', 'occurred_on' => '2026-11-29'],
            'nature', 'Elige la naturaleza del gasto: necesario, gusto o imprevisto.',
        ],
        'category of the wrong kind' => [
            ['type' => 'expense', 'amount' => '5', 'account_id' => 'bank', 'category_id' => 'salary', 'nature' => 'want', 'occurred_on' => '2026-11-29'],
            'category_id', 'La categoría "Sueldo" es de Ingreso y no corresponde a este movimiento.',
        ],
        'archived account' => [
            ['type' => 'expense', 'amount' => '5', 'account_id' => 'archived', 'nature' => 'want', 'occurred_on' => '2026-11-29'],
            'account_id', 'La cuenta "Vieja" está archivada.',
        ],
    ]);
});

describe('update and destroy', function () {
    beforeEach(fn () => signInForMovements());

    it('updates an expense and ignores an attempt to change its type', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $card = makeCard('Visa');
        $expense = $this->movements->recordExpense($bank, null, money('10'), '2026-11-10', Nature::Want);

        $this->put(route('movements.update', $expense), [
            'type' => 'income',
            'amount' => '15.25',
            'account_id' => $card->id,
            'nature' => 'unforeseen',
            'occurred_on' => '2026-11-11',
            'note' => 'Corregido',
        ])->assertSessionHasNoErrors();

        $expense->refresh();

        expect($expense->type)->toBe(TransactionType::Expense)
            ->and($expense->account_id)->toBe($card->id)
            ->and($expense->amount_cents)->toBe(1525)
            ->and($expense->nature)->toBe(Nature::Unforeseen)
            ->and($expense->occurred_on->toDateString())->toBe('2026-11-11')
            ->and(balanceOf($bank))->toBe(10000);
    });

    it('updates both rows of a transfer', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $cash = makeAccount('Efectivo', AccountType::Cash);
        $card = makeCard('Visa', '50');
        $transfer = $this->movements->recordTransfer($bank, $cash, money('10'), '2026-11-10');

        $this->put(route('movements.update', $transfer->out), [
            'amount' => '50',
            'from_account_id' => $bank->id,
            'to_account_id' => $card->id,
            'occurred_on' => '2026-11-12',
        ])->assertSessionHasNoErrors();

        expect(balanceOf($cash))->toBe(0)
            ->and(balanceOf($card))->toBe(0)
            ->and(balanceOf($bank))->toBe(5000);
    });

    it('soft deletes both rows of a transfer', function () {
        $bank = makeAccount('Banco', AccountType::Savings, '100');
        $cash = makeAccount('Efectivo', AccountType::Cash);
        $transfer = $this->movements->recordTransfer($bank, $cash, money('10'), '2026-11-10');

        $this->delete(route('movements.destroy', $transfer->in))->assertSessionHasNoErrors();

        expect(Transaction::count())->toBe(0)
            ->and(Transaction::withTrashed()->where('transfer_id', $transfer->id)->count())->toBe(2);
    });

    it('soft deletes a single movement', function () {
        $bank = makeAccount('Banco');
        $income = $this->movements->recordIncome($bank, null, money('10'), '2026-11-10');

        $this->delete(route('movements.destroy', $income))->assertSessionHasNoErrors();

        expect(Transaction::count())->toBe(0)
            ->and(Transaction::withTrashed()->find($income->id)->trashed())->toBeTrue();
    });
});

it('redirects guests to login on every movement route', function (string $method, string $routeName, bool $withMovement) {
    $bank = makeAccount('Banco');
    $income = app(TransactionService::class)->recordIncome($bank, null, money('1'), '2026-11-10');
    auth()->logout();

    $this->call($method, route($routeName, $withMovement ? $income : []))->assertRedirect(route('login'));
})->with([
    ['GET', 'movements.index', false],
    ['POST', 'movements.store', false],
    ['PUT', 'movements.update', true],
    ['DELETE', 'movements.destroy', true],
]);
