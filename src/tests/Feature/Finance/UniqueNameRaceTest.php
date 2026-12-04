<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CardBillingService;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Models\Account;
use App\Models\Category;

/*
| A race: another request inserts the same name between the service
| pre-check and the write, so the partial unique index fires (SQLSTATE
| 23505). The user must get the same Spanish message as the pre-check,
| never an HTTP 500. The race is simulated with services whose pre-check
| always answers "not taken".
*/

function accountServiceWithoutPreCheck(): AccountService
{
    $service = new class(app(CardBillingService::class)) extends AccountService
    {
        public function nameTaken(string $name, AccountType $type, ?int $exceptId = null): bool
        {
            return false;
        }
    };

    app()->instance(AccountService::class, $service);

    return $service;
}

function categoryServiceWithoutPreCheck(): CategoryService
{
    $service = new class extends CategoryService
    {
        public function nameTaken(string $name, CategoryKind $kind, ?int $parentId, ?int $exceptId = null): bool
        {
            return false;
        }
    };

    app()->instance(CategoryService::class, $service);

    return $service;
}

it('answers the duplicate account message, not a 500, when the unique index fires on create', function () {
    makeAccount('Ahorros', AccountType::Savings);
    accountServiceWithoutPreCheck();

    $this->post(route('accounts.store'), ['name' => ' ahorros ', 'type' => 'savings', 'opening_balance' => '0'])
        ->assertRedirect()
        ->assertSessionHasErrors(['form' => AccountService::DUPLICATE_NAME_MESSAGE]);

    expect(Account::count())->toBe(1);
});

it('maps the account unique index on every write of the service', function () {
    $card = makeCard('Visa');
    makeAccount('Ahorros', AccountType::Savings);
    $other = makeAccount('Otra', AccountType::Savings);
    $archived = makeAccount('Vieja', AccountType::Savings);
    app(AccountService::class)->archive($archived);
    makeAccount('Vieja', AccountType::Savings);
    $service = accountServiceWithoutPreCheck();

    expect(fn () => $service->create('VISA', AccountType::CreditCard, money('0'), null, 15, 5, 5))
        ->toThrow(FinanceException::class, AccountService::DUPLICATE_NAME_MESSAGE)
        ->and(fn () => $service->rename($other, 'AHORROS'))
        ->toThrow(FinanceException::class, AccountService::DUPLICATE_NAME_MESSAGE)
        ->and(fn () => $service->unarchive($archived))
        ->toThrow(FinanceException::class, AccountService::DUPLICATE_NAME_MESSAGE);

    expect(Account::count())->toBe(5)
        ->and($card->billingRules()->count())->toBe(1)
        ->and($other->fresh()->name)->toBe('Otra')
        ->and($archived->fresh()->isArchived())->toBeTrue();
});

it('answers the duplicate category message, not a 500, when the unique index fires', function () {
    $parent = makeCategory('Hogar', CategoryKind::Expense);
    app(CategoryService::class)->create('Luz', CategoryKind::Expense, $parent);
    $sibling = app(CategoryService::class)->create('Agua', CategoryKind::Expense, $parent);
    $archived = makeCategory('Ocio', CategoryKind::Expense);
    app(CategoryService::class)->archive($archived);
    makeCategory('Ocio', CategoryKind::Expense);
    $service = categoryServiceWithoutPreCheck();

    $this->post(route('categories.store'), ['name' => 'HOGAR', 'kind' => 'expense'])
        ->assertRedirect()
        ->assertSessionHasErrors(['form' => CategoryService::DUPLICATE_NAME_MESSAGE]);

    expect(fn () => $service->create(' luz ', CategoryKind::Expense, $parent))
        ->toThrow(FinanceException::class, CategoryService::DUPLICATE_NAME_MESSAGE)
        ->and(fn () => $service->rename($sibling, 'LUZ'))
        ->toThrow(FinanceException::class, CategoryService::DUPLICATE_NAME_MESSAGE)
        ->and(fn () => $service->unarchive($archived))
        ->toThrow(FinanceException::class, CategoryService::DUPLICATE_NAME_MESSAGE);

    expect(Category::count())->toBe(5)
        ->and($sibling->fresh()->name)->toBe('Agua')
        ->and($archived->fresh()->isArchived())->toBeTrue();
});
