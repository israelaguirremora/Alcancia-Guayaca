<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\PaymentInput;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Models\Account;
use App\Models\CardBillingRule;
use App\Models\Category;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Ownership\MissingOwnerException;
use App\Ownership\Owner;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Two users, A and B. A owns one of everything; B only sees and touches its
| own rows. Every route with a model parameter and every id field of every
| FormRequest is covered.
*/

/**
 * Snapshot of every domain table across users (to prove nothing changed).
 *
 * @return array<string, mixed>
 */
function allDomainRows(): array
{
    return [
        Account::acrossAllUsers()->orderBy('id')->get()->toArray(),
        Category::acrossAllUsers()->orderBy('id')->get()->toArray(),
        Transaction::acrossAllUsers()->withTrashed()->orderBy('id')->get()->toArray(),
        CardBillingRule::acrossAllUsers()->orderBy('id')->get()->toArray(),
        PaymentTemplate::acrossAllUsers()->orderBy('id')->get()->toArray(),
        PaymentOccurrence::acrossAllUsers()->orderBy('id')->get()->toArray(),
    ];
}

function templateFor(string $name, string $kind = 'expense', ?Account $account = null, ?Category $category = null): PaymentTemplate
{
    return app(ScheduledPaymentService::class)->create(new TemplateData(
        name: $name, kind: $kind, recurrence: 'monthly', startsOn: '2026-12-01', dayFrom: 15, dayTo: 15,
        durationValue: null, durationUnit: null, amountMode: 'fixed', amountMin: Money::parse('10'), amountMax: null,
        account: $account, category: $category,
    ));
}

beforeEach(function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->a = User::factory()->create();
    $this->b = User::factory()->create();

    // A owns one of everything.
    $this->actingAs($this->a);
    $this->accountA = makeAccount('Banco de A', AccountType::Savings, '500');
    $this->fundA = makeAccount('Fondo de A', AccountType::Investment, '0');
    $this->archivedA = app(\App\Finance\AccountService::class)->archive(makeAccount('Vieja de A', AccountType::Cash));
    $this->cardA = makeCard('Tarjeta de A', '20', 25, 10, 3);
    $this->categoryA = makeCategory('Hogar de A', CategoryKind::Expense);
    $this->childA = app(CategoryService::class)->create('Luz de A', CategoryKind::Expense, $this->categoryA);
    $this->movementA = app(TransactionService::class)->recordExpense($this->accountA, $this->categoryA, money('5'), '2026-12-01', Nature::Necessary);
    $this->refundA = app(TransactionService::class)->recordRefund($this->movementA, $this->accountA, money('1'), '2026-12-01');
    app(TransactionService::class)->recordTransfer($this->accountA, $this->fundA, money('50'), '2026-12-01');
    $this->templateA = templateFor('Agua de A', 'expense', $this->accountA, $this->categoryA);
    app(ScheduledPaymentService::class)->skip($this->templateA, '2027-01-01');

    // B has its own account, category, movement and template.
    $this->actingAs($this->b);
    $this->accountB = makeAccount('Banco de B', AccountType::Savings, '100');
    $this->categoryB = makeCategory('Hogar de B', CategoryKind::Expense);
    $this->movementB = app(TransactionService::class)->recordExpense($this->accountB, null, money('1'), '2026-12-01', Nature::Want);
    $this->templateB = templateFor('Agua de B', 'expense', $this->accountB);

    // Created on demand by transferOfB(), contributionOfB() and refundOfB().
    $this->transferB = null;
    $this->contributionB = null;
    $this->refundB = null;
});

// --- What B sees ---

it('lists only the user own rows on every page', function () {
    $this->get(route('accounts.index'))->assertInertia(fn (Assert $page) => $page
        ->has('accounts', 1)
        ->where('accounts.0.name', 'Banco de B')
        ->where('totals.available_formatted', '99.00')
        ->where('totals.card_debt_formatted', '0.00'));

    $this->get(route('categories.index'))->assertInertia(fn (Assert $page) => $page
        ->has('categories', 1)
        ->where('categories.0.name', 'Hogar de B'));

    $this->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
        ->has('movements', 1)
        ->has('accountOptions', 1));

    $this->get(route('scheduled.index'))->assertInertia(fn (Assert $page) => $page
        ->has('pending', 1)
        ->where('pending.0.name', 'Agua de B')
        ->has('templates.active', 1)
        ->has('history', 0)
        ->has('options.investment_accounts', 0));
});

it('builds the dashboard and the movement modal data from the user own rows', function () {
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('expenses.totals.2.formatted', '1.00')
        ->has('payments', 1)
        ->where('payments.0.name', 'Agua de B')
        ->has('alerts', 0)
        ->has('savings.accounts', 0)
        ->has('savings.history', 0)
        ->has('movementForm.accounts', 1)
        ->where('movementForm.accounts.0.name', 'Banco de B')
        ->where('movementForm.categories.expense', fn ($tree) => collect($tree)->pluck('name')->all() === ['Hogar de B'])
        ->has('movementForm.categories.income', 0));
});

it('shows A its own data, untouched by B', function () {
    $this->actingAs($this->a);

    $this->get(route('accounts.index'))->assertInertia(fn (Assert $page) => $page->has('accounts', 4));
    $this->get(route('scheduled.index'))->assertInertia(fn (Assert $page) => $page->has('history', 1));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('savings.accounts', 1)
        ->where('savings.total_formatted', '50.00'));
});

// --- Routes with a model parameter ---

/** Every route with a model parameter, with how to call it for A's rows. */
function crossRoutes(): array
{
    return [
        'accounts.update' => ['PUT', fn () => ['account' => test()->accountA], ['name' => 'X', 'counts_as_available' => true]],
        'accounts.archive' => ['POST', fn () => ['account' => test()->accountA], []],
        'accounts.unarchive' => ['POST', fn () => ['account' => test()->archivedA], []],
        'categories.update' => ['PUT', fn () => ['category' => test()->categoryA], ['name' => 'X']],
        'categories.archive' => ['POST', fn () => ['category' => test()->categoryA], []],
        'categories.unarchive' => ['POST', fn () => ['category' => test()->categoryA], []],
        'categories.deletion' => ['GET', fn () => ['category' => test()->categoryA], []],
        'categories.destroy' => ['DELETE', fn () => ['category' => test()->childA], []],
        'movements.update' => ['PUT', fn () => ['transaction' => test()->movementA], ['amount' => '1', 'account_id' => test()->accountB->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']],
        'movements.destroy' => ['DELETE', fn () => ['transaction' => test()->movementA], []],
        'refunds.update' => ['PUT', fn () => ['transaction' => test()->refundA], ['amount' => '1', 'account_id' => test()->accountB->id, 'occurred_on' => '2026-12-01']],
        'scheduled.templates.update' => ['PUT', fn () => ['template' => test()->templateA], ['name' => 'X']],
        'scheduled.templates.archive' => ['POST', fn () => ['template' => test()->templateA], []],
        'scheduled.templates.destroy' => ['DELETE', fn () => ['template' => test()->templateA], []],
        'scheduled.occurrences.skip' => ['POST', fn () => ['template' => test()->templateA, 'period' => '2026-12'], []],
        'scheduled.occurrences.unskip' => ['POST', fn () => ['template' => test()->templateA, 'period' => '2027-01'], []],
        'scheduled.occurrences.adjust' => ['PUT', fn () => ['template' => test()->templateA, 'period' => '2026-12'], ['due_on' => '2026-12-20', 'amount_min' => '5']],
        'scheduled.occurrences.pay' => ['POST', fn () => ['template' => test()->templateA, 'period' => '2026-12'], ['amount' => '1', 'account_id' => test()->accountB->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']],
    ];
}

it('answers 404 to B on a row of A and changes nothing', function (string $routeName) {
    [$method, $parameters, $data] = crossRoutes()[$routeName];
    $before = allDomainRows();

    $this->call($method, route($routeName, $parameters()), $data)->assertNotFound();

    expect(allDomainRows())->toBe($before);
})->with([
    'accounts.update',
    'accounts.archive',
    'accounts.unarchive',
    'categories.update',
    'categories.archive',
    'categories.unarchive',
    'categories.deletion',
    'categories.destroy',
    'movements.update',
    'movements.destroy',
    'refunds.update',
    'scheduled.templates.update',
    'scheduled.templates.archive',
    'scheduled.templates.destroy',
    'scheduled.occurrences.skip',
    'scheduled.occurrences.unskip',
    'scheduled.occurrences.adjust',
    'scheduled.occurrences.pay',
]);

it('covers every route with a model parameter', function () {
    $withModel = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => array_intersect($route->parameterNames(), ['account', 'category', 'transaction', 'template']) !== [])
        ->map(fn ($route) => $route->getName())
        ->sort()->values()->all();

    expect($withModel)->toBe(collect(array_keys(crossRoutes()))->sort()->values()->all());
});

// --- Id fields of every FormRequest ---

it('rejects ids of another user in every id field, without effects', function (string $routeName, Closure $request, array $errors) {
    [$method, $parameters, $data] = $request();
    $before = allDomainRows();

    $this->call($method, route($routeName, $parameters), $data)->assertSessionHasErrors($errors);

    expect(allDomainRows())->toBe($before);
})->with([
    'movement account' => ['movements.store', fn () => ['POST', [], ['type' => 'expense', 'amount' => '1', 'account_id' => test()->accountA->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']], ['account_id' => 'El valor seleccionado en pagado con no existe.']],
    'movement category' => ['movements.store', fn () => ['POST', [], ['type' => 'expense', 'amount' => '1', 'account_id' => test()->accountB->id, 'category_id' => test()->categoryA->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']], ['category_id' => 'El valor seleccionado en categoría no existe.']],
    'transfer from' => ['movements.store', fn () => ['POST', [], ['type' => 'transfer', 'amount' => '1', 'from_account_id' => test()->accountA->id, 'to_account_id' => test()->accountB->id, 'occurred_on' => '2026-12-01']], ['from_account_id' => 'El valor seleccionado en desde no existe.']],
    'transfer to' => ['movements.store', fn () => ['POST', [], ['type' => 'transfer', 'amount' => '1', 'from_account_id' => test()->accountB->id, 'to_account_id' => test()->cardA->id, 'occurred_on' => '2026-12-01']], ['to_account_id' => 'El valor seleccionado en hacia no existe.']],
    'movement edit account' => ['movements.update', fn () => ['PUT', ['transaction' => test()->movementB], ['amount' => '1', 'account_id' => test()->accountA->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']], ['account_id' => 'El valor seleccionado en pagado con no existe.']],
    'category parent' => ['categories.store', fn () => ['POST', [], ['name' => 'Luz', 'kind' => 'expense', 'parent_id' => test()->categoryA->id]], ['parent_id' => 'El valor seleccionado en categoría padre no existe.']],
    'reassign target' => ['categories.destroy', fn () => ['DELETE', ['category' => test()->categoryB], ['resolution' => 'reassign', 'target_id' => test()->categoryA->id]], ['target_id' => 'El valor seleccionado en categoría de destino no existe.']],
    'template account' => ['scheduled.templates.store', fn () => ['POST', [], ['name' => 'Aporte', 'kind' => 'contribution', 'recurrence' => 'monthly', 'starts_month' => '2026-12', 'duration_mode' => 'permanent', 'amount_mode' => 'fixed', 'amount_min' => '10', 'day_from' => '20', 'day_to' => '20', 'alert_days_before' => '3', 'account_id' => test()->fundA->id]], ['account_id' => 'El valor seleccionado en cuenta de inversión no existe.']],
    'template category' => ['scheduled.templates.store', fn () => ['POST', [], ['name' => 'Luz', 'kind' => 'expense', 'recurrence' => 'monthly', 'starts_month' => '2026-12', 'duration_mode' => 'permanent', 'amount_mode' => 'fixed', 'amount_min' => '10', 'day_from' => '20', 'day_to' => '20', 'alert_days_before' => '3', 'category_id' => test()->categoryA->id]], ['category_id' => 'El valor seleccionado en categoría no existe.']],
    'template edit account' => ['scheduled.templates.update', fn () => ['PUT', ['template' => test()->templateB], ['name' => 'Agua', 'duration_mode' => 'permanent', 'amount_mode' => 'fixed', 'amount_min' => '10', 'day_from' => '15', 'day_to' => '15', 'alert_days_before' => '3', 'account_id' => test()->accountA->id]], ['account_id' => 'El valor seleccionado en cuenta no existe.']],
    'payment account' => ['scheduled.occurrences.pay', fn () => ['POST', ['template' => test()->templateB, 'period' => '2026-12'], ['amount' => '1', 'account_id' => test()->accountA->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']], ['account_id' => 'El valor seleccionado en pagado con no existe.']],
    'payment category' => ['scheduled.occurrences.pay', fn () => ['POST', ['template' => test()->templateB, 'period' => '2026-12'], ['amount' => '1', 'account_id' => test()->accountB->id, 'category_id' => test()->categoryA->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']], ['category_id' => 'El valor seleccionado en categoría no existe.']],
    'movement edit category' => ['movements.update', fn () => ['PUT', ['transaction' => test()->movementB], ['amount' => '1', 'account_id' => test()->accountB->id, 'category_id' => test()->categoryA->id, 'nature' => 'want', 'occurred_on' => '2026-12-01']], ['category_id' => 'El valor seleccionado en categoría no existe.']],
    'transfer edit from' => ['movements.update', fn () => ['PUT', ['transaction' => transferOfB()->out], ['amount' => '1', 'from_account_id' => test()->accountA->id, 'to_account_id' => test()->accountB->id, 'occurred_on' => '2026-12-01']], ['from_account_id' => 'El valor seleccionado en desde no existe.']],
    'transfer edit to' => ['movements.update', fn () => ['PUT', ['transaction' => transferOfB()->out], ['amount' => '1', 'from_account_id' => test()->accountB->id, 'to_account_id' => test()->fundA->id, 'occurred_on' => '2026-12-01']], ['to_account_id' => 'El valor seleccionado en hacia no existe.']],
    'template edit category' => ['scheduled.templates.update', fn () => ['PUT', ['template' => test()->templateB], ['name' => 'Agua', 'duration_mode' => 'permanent', 'amount_mode' => 'fixed', 'amount_min' => '10', 'day_from' => '15', 'day_to' => '15', 'alert_days_before' => '3', 'account_id' => test()->accountB->id, 'category_id' => test()->categoryA->id]], ['category_id' => 'El valor seleccionado en categoría no existe.']],
    'contribution payment from' => ['scheduled.occurrences.pay', fn () => ['POST', ['template' => contributionOfB(), 'period' => '2026-12'], ['amount' => '1', 'from_account_id' => test()->accountA->id, 'to_account_id' => contributionOfB()->account_id, 'occurred_on' => '2026-12-01']], ['from_account_id' => 'El valor seleccionado en desde no existe.']],
    'refund expense' => ['refunds.store', fn () => ['POST', [], ['refund_of_id' => test()->movementA->id, 'amount' => '1', 'account_id' => test()->accountB->id, 'occurred_on' => '2026-12-01']], ['refund_of_id' => 'El valor seleccionado en gasto que se reembolsa no existe.']],
    'refund account' => ['refunds.store', fn () => ['POST', [], ['refund_of_id' => test()->movementB->id, 'amount' => '1', 'account_id' => test()->accountA->id, 'occurred_on' => '2026-12-01']], ['account_id' => 'El valor seleccionado en se devuelve a no existe.']],
    'refund edit account' => ['refunds.update', fn () => ['PUT', ['transaction' => refundOfB()], ['amount' => '1', 'account_id' => test()->cardA->id, 'occurred_on' => '2026-12-01']], ['account_id' => 'El valor seleccionado en se devuelve a no existe.']],
    'contribution payment to' => ['scheduled.occurrences.pay', fn () => ['POST', ['template' => contributionOfB(), 'period' => '2026-12'], ['amount' => '1', 'from_account_id' => test()->accountB->id, 'to_account_id' => test()->fundA->id, 'occurred_on' => '2026-12-01']], ['to_account_id' => 'El valor seleccionado en hacia no existe.']],
]);

it('gives an id of another user the same error as a missing id', function () {
    $missing = Account::acrossAllUsers()->max('id') + 100;

    $this->post(route('movements.store'), ['type' => 'expense', 'amount' => '1', 'account_id' => $missing, 'nature' => 'want', 'occurred_on' => '2026-12-01'])
        ->assertSessionHasErrors(['account_id' => 'El valor seleccionado en pagado con no existe.']);

    $missingMovement = Transaction::acrossAllUsers()->withTrashed()->max('id') + 100;

    $this->post(route('refunds.store'), ['refund_of_id' => $missingMovement, 'amount' => '1', 'account_id' => $this->accountB->id, 'occurred_on' => '2026-12-01'])
        ->assertSessionHasErrors(['refund_of_id' => 'El valor seleccionado en gasto que se reembolsa no existe.']);
    $this->put(route('refunds.update', ['transaction' => $missingMovement]), ['amount' => '1', 'account_id' => $this->accountB->id, 'occurred_on' => '2026-12-01'])
        ->assertNotFound();
});

it('offers only the user own expenses as refund candidates', function () {
    $this->getJson(route('refunds.candidates'))
        ->assertOk()
        ->assertJsonCount(1, 'expenses')
        ->assertJsonPath('expenses.0.id', $this->movementB->id);

    $this->getJson(route('refunds.candidates', ['q' => 'de A']))->assertOk()->assertJsonCount(0, 'expenses');

    $this->actingAs($this->a);
    $this->getJson(route('refunds.candidates'))
        ->assertJsonCount(1, 'expenses')
        ->assertJsonPath('expenses.0.id', $this->movementA->id)
        ->assertJsonPath('expenses.0.remaining_formatted', '4.00');
});

/** A transfer of B (created once per test), for the transfer edit id fields. */
function transferOfB(): \App\Finance\Transfer
{
    return test()->transferB ??= app(TransactionService::class)->recordTransfer(test()->accountB, makeAccount('Caja de B', AccountType::Cash), money('1'), '2026-12-01');
}

/** A refund of B (created once per test), for the refund edit id field. */
function refundOfB(): Transaction
{
    return test()->refundB ??= app(TransactionService::class)->recordRefund(test()->movementB, test()->accountB, money('1'), '2026-12-01');
}

/** A contribution template of B (created once per test). */
function contributionOfB(): PaymentTemplate
{
    return test()->contributionB ??= templateFor('Aporte de B', 'contribution', makeAccount('Fondo de B', AccountType::Investment));
}

// --- Dashboard series and alerts ---

it('alerts each user only on its own accounts and occurrences', function () {
    $this->actingAs($this->a);
    makeAccount('Sobregiro de A', AccountType::Checking, '-10');
    app(ScheduledPaymentService::class)->create(new TemplateData(
        name: 'Gas de A', kind: 'expense', recurrence: 'monthly', startsOn: '2026-12-01', dayFrom: 3, dayTo: 3,
        durationValue: null, durationUnit: null, amountMode: 'fixed', amountMin: Money::parse('10'), amountMax: null,
        account: $this->accountA,
    ));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('alerts', fn ($alerts) => collect($alerts)->pluck('title')->sort()->values()->all() === ['Gas de A vence mañana', 'Saldo negativo en Sobregiro de A']));

    $this->actingAs($this->b);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('alerts', 0));
});

it('builds the income series and the investment history from the user own rows', function () {
    $this->actingAs($this->a);
    app(TransactionService::class)->recordIncome($this->accountA, null, money('300'), '2026-12-01');

    $this->actingAs($this->b);
    $fundB = makeAccount('Fondo de B', AccountType::Investment);
    app(TransactionService::class)->recordIncome($this->accountB, null, money('10'), '2026-12-01');
    app(TransactionService::class)->recordTransfer($this->accountB, $fundB, money('20'), '2026-12-01');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('income.totals.2.formatted', '10.00')
        ->where('expenses.totals.2.formatted', '1.00')
        ->has('savings.history', 1)
        ->where('savings.history.0.formatted', '20.00')
        ->where('savings.total_formatted', '20.00'));

    $this->actingAs($this->a);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('income.totals.2.formatted', '300.00')
        // 5.00 minus A's 1.00 refund.
        ->where('expenses.totals.2.formatted', '4.00')
        ->has('savings.history', 1)
        ->where('savings.history.0.formatted', '50.00'));
});

// --- Names, fail closed, transfers, guests ---

it('keeps account and category names unique per user', function () {
    $this->post(route('accounts.store'), ['name' => 'Banco de A', 'type' => 'savings', 'opening_balance' => '0'])->assertSessionHasNoErrors();
    $this->post(route('categories.store'), ['name' => 'Hogar de A', 'kind' => 'expense'])->assertSessionHasNoErrors();

    $this->post(route('accounts.store'), ['name' => ' banco de b ', 'type' => 'savings', 'opening_balance' => '0'])
        ->assertSessionHasErrors(['name' => 'Ya existe una cuenta activa con ese nombre y tipo.']);
    $this->post(route('categories.store'), ['name' => 'HOGAR DE B', 'kind' => 'expense'])
        ->assertSessionHasErrors(['form' => CategoryService::DUPLICATE_NAME_MESSAGE]);

    expect(Account::count())->toBe(2)
        ->and(Category::count())->toBe(2);
});

it('fails closed without an authenticated user or an explicit owner', function () {
    auth()->logout();

    expect(fn () => Account::query()->get())->toThrow(MissingOwnerException::class)
        ->and(fn () => Transaction::query()->count())->toThrow(MissingOwnerException::class)
        ->and(fn () => Account::create(['name' => 'Suelta', 'type' => 'cash', 'opening_balance_cents' => 0, 'counts_as_available' => true]))
        ->toThrow(MissingOwnerException::class);

    expect(Owner::actAs($this->a, fn () => Account::count()))->toBe(4);
});

it('rejects a transfer between accounts of different users', function () {
    $accountA = Account::acrossAllUsers()->findOrFail($this->accountA->id);

    expect(fn () => app(TransactionService::class)->recordTransfer($this->accountB, $accountA, money('1'), '2026-12-01'))
        ->toThrow(FinanceException::class, 'La cuenta seleccionada no existe.')
        ->and(fn () => app(TransactionService::class)->recordTransfer($accountA, $this->accountB, money('1'), '2026-12-01'))
        ->toThrow(FinanceException::class, 'La cuenta seleccionada no existe.');
});

it('does not pay an occurrence of B with accounts of A through the service', function () {
    $accountA = Account::acrossAllUsers()->findOrFail($this->accountA->id);

    expect(fn () => app(ScheduledPaymentService::class)->pay($this->templateB, '2026-12-01', new PaymentInput(money('1'), '2026-12-01', account: $accountA, nature: Nature::Want)))
        ->toThrow(FinanceException::class, 'La cuenta seleccionada no existe.');
});

it('still sends guests to the login', function () {
    auth()->logout();

    $this->get(route('accounts.index'))->assertRedirect(route('login'));
});
