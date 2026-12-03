<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Finance\Money;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Models\Account;
use App\Models\Category;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use App\Models\User;

beforeEach(function () {
    freezeGuayaquil('2026-11-15 12:00');
    $this->categories = app(CategoryService::class);
    $this->movements = app(TransactionService::class);
    $this->bank = makeAccount('Banco', AccountType::Savings, '1000');

    $this->home = makeCategory('Hogar', CategoryKind::Expense);
    $this->power = $this->categories->create('Luz', CategoryKind::Expense, $this->home);
    $this->water = $this->categories->create('Agua', CategoryKind::Expense, $this->home);
    $this->food = makeCategory('Comida', CategoryKind::Expense);
});

function expenseIn(Category $category, string $amount = '5'): Transaction
{
    return app(TransactionService::class)->recordExpense(Account::where('name', 'Banco')->sole(), $category, money($amount), '2026-11-10', Nature::Necessary);
}

it('deletes a parent with its children when there are no movements', function () {
    expect($this->categories->deletionSummary($this->home))->toBe(['children' => 2, 'active_movements' => 0, 'templates' => 0, 'active_templates' => 0, 'archived_templates' => 0]);

    expect($this->categories->delete($this->home))->toBeTrue();

    expect(Category::whereIn('id', [$this->home->id, $this->power->id, $this->water->id])->count())->toBe(0)
        ->and(Category::whereKey($this->food->id)->exists())->toBeTrue();
});

it('deletes a child alone', function () {
    expect($this->categories->deletionSummary($this->power))->toBe(['children' => 0, 'active_movements' => 0, 'templates' => 0, 'active_templates' => 0, 'archived_templates' => 0]);

    $this->categories->delete($this->power);

    expect(Category::whereKey($this->power->id)->exists())->toBeFalse()
        ->and(Category::whereKey($this->home->id)->exists())->toBeTrue()
        ->and(Category::whereKey($this->water->id)->exists())->toBeTrue();
});

it('ignores soft deleted movements and clears their category', function () {
    $deleted = expenseIn($this->power);
    $this->movements->delete($deleted);

    expect($this->categories->deletionSummary($this->home)['active_movements'])->toBe(0);

    $this->categories->delete($this->home);

    expect(Transaction::withTrashed()->find($deleted->id)->category_id)->toBeNull();
});

it('requires a way out when the tree has active movements', function () {
    expenseIn($this->water);

    expect($this->categories->deletionSummary($this->home)['active_movements'])->toBe(1);

    expect(fn () => $this->categories->delete($this->home))
        ->toThrow(FinanceException::class, 'La categoría «Hogar» tiene 1 movimiento activo:');

    expect(Category::whereKey($this->home->id)->exists())->toBeTrue();
});

it('uses the plural when the tree has several active movements', function () {
    expenseIn($this->water);
    expenseIn($this->water);

    expect(fn () => $this->categories->delete($this->home))
        ->toThrow(FinanceException::class, 'La categoría «Hogar» tiene 2 movimientos activos:');
});

it('archives the tree instead of deleting it', function () {
    expenseIn($this->power);

    expect($this->categories->delete($this->home, CategoryService::DELETE_ARCHIVE))->toBeFalse();

    expect($this->home->fresh()->isArchived())->toBeTrue()
        ->and($this->power->fresh()->isArchived())->toBeTrue()
        ->and($this->water->fresh()->isArchived())->toBeTrue();
});

it('reassigns the movements of the tree and deletes it', function () {
    $a = expenseIn($this->home);
    $b = expenseIn($this->power);
    $deleted = expenseIn($this->water);
    $this->movements->delete($deleted);

    $this->categories->delete($this->home, CategoryService::DELETE_REASSIGN, $this->food);

    expect($a->fresh()->category_id)->toBe($this->food->id)
        ->and($b->fresh()->category_id)->toBe($this->food->id)
        ->and(Transaction::withTrashed()->find($deleted->id)->category_id)->toBeNull()
        ->and(Category::whereKey($this->home->id)->exists())->toBeFalse();
});

it('leaves the movements without category and deletes the tree', function () {
    $a = expenseIn($this->power);

    $this->categories->delete($this->home, CategoryService::DELETE_UNCATEGORIZE);

    expect($a->fresh()->category_id)->toBeNull()
        ->and(Category::whereKey($this->power->id)->exists())->toBeFalse();
});

it('rejects an invalid reassignment target', function (string $case, string $message) {
    expenseIn($this->power);
    $target = match ($case) {
        'income' => makeCategory('Sueldo', CategoryKind::Income),
        'archived' => $this->categories->archive(makeCategory('Vieja', CategoryKind::Expense)),
        'inside' => $this->water,
        'missing' => null,
    };

    expect(fn () => $this->categories->delete($this->home, CategoryService::DELETE_REASSIGN, $target))
        ->toThrow(FinanceException::class, $message);

    expect(Category::whereKey($this->home->id)->exists())->toBeTrue()
        ->and(Transaction::sole()->category_id)->toBe($this->power->id);
})->with([
    'another kind' => ['income', 'es de otro tipo'],
    'archived' => ['archived', 'está archivada'],
    'inside the tree' => ['inside', 'también se va a borrar'],
    'missing' => ['missing', 'Elige la categoría'],
]);

describe('http', function () {
    beforeEach(fn () => $this->actingAs(ensureOwner()));

    it('returns the deletion summary as read-only JSON', function () {
        expenseIn($this->power);

        $this->getJson(route('categories.deletion', $this->home))
            ->assertOk()
            ->assertExactJson(['children' => 2, 'active_movements' => 1, 'templates' => 0, 'active_templates' => 0, 'archived_templates' => 0]);
    });

    it('asks for a way out and a target through the endpoint', function () {
        expenseIn($this->power);

        $this->from(route('categories.index'))
            ->delete(route('categories.destroy', $this->home))
            ->assertSessionHasErrors('form');

        $this->delete(route('categories.destroy', $this->home), ['resolution' => 'reassign'])
            ->assertSessionHasErrors(['target_id' => 'Elige la categoría a la que se moverán los movimientos.']);

        expect(Category::whereKey($this->home->id)->exists())->toBeTrue();
    });

    it('reassigns and deletes through the endpoint', function () {
        $movement = expenseIn($this->power);

        $this->delete(route('categories.destroy', $this->home), ['resolution' => 'reassign', 'target_id' => $this->food->id])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHasNoErrors();

        expect($movement->fresh()->category_id)->toBe($this->food->id)
            ->and(Category::whereKey($this->home->id)->exists())->toBeFalse();
    });
});

it('redirects guests to login on the delete routes', function (string $method, string $routeName) {
    auth()->logout();

    $this->call($method, route($routeName, $this->home))->assertRedirect(route('login'));

    expect(Category::acrossAllUsers()->whereKey($this->home->id)->exists())->toBeTrue();
})->with([
    ['GET', 'categories.deletion'],
    ['DELETE', 'categories.destroy'],
]);

// --- Scheduled payment templates using the category ---

function templateIn(Category $category, string $name): PaymentTemplate
{
    return app(ScheduledPaymentService::class)->create(new TemplateData(
        name: $name, kind: 'expense', recurrence: 'monthly', startsOn: '2026-11-01', dayFrom: 15, dayTo: 15,
        durationValue: null, durationUnit: null, amountMode: 'fixed', amountMin: Money::parse('10'), amountMax: null,
        category: $category,
    ));
}

it('counts the active and archived templates of the tree in the summary', function () {
    templateIn($this->power, 'Luz');
    app(ScheduledPaymentService::class)->archive(templateIn($this->home, 'Vieja'));
    templateIn($this->food, 'Fuera');

    expect($this->categories->deletionSummary($this->home))->toMatchArray([
        'templates' => 2, 'active_templates' => 1, 'archived_templates' => 1,
    ]);
});

it('moves the templates to the target when reassigning', function () {
    expenseIn($this->power);
    $template = templateIn($this->water, 'Agua');

    $this->categories->delete($this->home, CategoryService::DELETE_REASSIGN, $this->food);

    expect($template->refresh()->category_id)->toBe($this->food->id);
});

it('leaves the templates without category when uncategorizing or deleting directly', function (bool $withMovements) {
    if ($withMovements) {
        expenseIn($this->power);
    }

    $template = templateIn($this->power, 'Luz');

    $this->categories->delete($this->home, $withMovements ? CategoryService::DELETE_UNCATEGORIZE : null);

    expect($template->refresh()->category_id)->toBeNull()
        ->and(Category::whereKey($this->home->id)->exists())->toBeFalse();
})->with(['uncategorize' => [true], 'no movements' => [false]]);

it('does not touch the templates when archiving', function () {
    expenseIn($this->power);
    $template = templateIn($this->power, 'Luz');

    $this->categories->delete($this->home, CategoryService::DELETE_ARCHIVE);

    expect($template->refresh()->category_id)->toBe($this->power->id);
});
