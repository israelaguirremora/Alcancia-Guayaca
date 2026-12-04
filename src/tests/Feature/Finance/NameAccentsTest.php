<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Models\Account;
use App\Models\Category;
use App\Ownership\Owner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
| Accents and Ñ in unique names. lower() follows the database ctype
| (en_US.utf8 in development and tests), which folds Ñ/ñ and Ú/ú. Accents
| are not removed: "Nandu" and "Ñandú" are different names.
*/

it('treats Ñ and accented capitals as the same account name in the service', function () {
    makeAccount('Ahorros Ñandú', AccountType::Savings);

    expect(app(AccountService::class)->nameTaken('ahorros ñandú', AccountType::Savings))->toBeTrue()
        ->and(app(AccountService::class)->nameTaken('Ahorros Nandu', AccountType::Savings))->toBeFalse()
        ->and(fn () => makeAccount('ahorros ñandú', AccountType::Savings))
        ->toThrow(FinanceException::class, AccountService::DUPLICATE_NAME_MESSAGE);
});

it('treats Ñ and accented capitals as the same account name in the index', function () {
    makeAccount('Ahorros Ñandú', AccountType::Savings);
    $owner = Owner::requireId();

    expect(fn () => DB::transaction(fn () => Account::create([
        'user_id' => $owner, 'name' => 'ahorros ñandú', 'type' => 'savings', 'opening_balance_cents' => 0, 'counts_as_available' => true,
    ])))->toThrow(UniqueConstraintViolationException::class, AccountService::NAME_INDEX);

    Account::create(['user_id' => $owner, 'name' => 'Ahorros Nandu', 'type' => 'savings', 'opening_balance_cents' => 0, 'counts_as_available' => true]);

    expect(Account::count())->toBe(2);
});

it('treats Ñ and accented capitals as the same category name in the service and the index', function () {
    $parent = makeCategory('Señales Ópticas', CategoryKind::Expense);
    $owner = Owner::requireId();

    expect(app(CategoryService::class)->nameTaken('SEÑALES ÓPTICAS', CategoryKind::Expense, null))->toBeTrue()
        ->and(app(CategoryService::class)->nameTaken('Senales Opticas', CategoryKind::Expense, null))->toBeFalse()
        ->and(fn () => makeCategory('señales ópticas', CategoryKind::Expense))
        ->toThrow(FinanceException::class, CategoryService::DUPLICATE_NAME_MESSAGE)
        ->and(fn () => DB::transaction(fn () => Category::create([
            'user_id' => $owner, 'name' => ' SEÑALES ÓPTICAS ', 'kind' => 'expense', 'parent_id' => null,
        ])))->toThrow(UniqueConstraintViolationException::class, CategoryService::NAME_INDEX);

    // Same name under a parent (another level) is allowed.
    app(CategoryService::class)->create('Señales ópticas', CategoryKind::Expense, $parent);

    expect(Category::count())->toBe(2);
});
