<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CardBillingService;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Ownership\Owner;
use Illuminate\Support\Facades\DB;

/*
| Whitespace at the edges of unique names. SQL btrim() only strips plain
| spaces, so the services strip every kind of edge whitespace (tab, newline,
| no-break space, ideographic space…) before checking and saving: the stored
| name never has it, and the pre-check and the index see the same value.
*/

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('stores account names without tabs, newlines or Unicode spaces at the edges', function () {
    $service = app(AccountService::class);

    $account = $service->create("\tAhorros\n", AccountType::Savings, money('0'));
    expect($account->fresh()->name)->toBe('Ahorros');

    $service->rename($account, "\u{00A0}Caja  chica\r\n\u{3000}");
    expect($account->fresh()->name)->toBe('Caja  chica');

    $card = $service->create("\n Visa\t", AccountType::CreditCard, money('0'), null, 15, 5, 3);
    expect($card->fresh()->name)->toBe('Visa');

    expect(fn () => $service->create("\t\n\u{00A0}", AccountType::Cash, money('0')))
        ->toThrow(FinanceException::class, 'El nombre de la cuenta es obligatorio.');
});

it('finds an account name taken whatever whitespace surrounds it', function () {
    makeAccount('Ahorros', AccountType::Savings);
    $service = app(AccountService::class);

    expect($service->nameTaken("\tahorros\n", AccountType::Savings))->toBeTrue()
        ->and($service->nameTaken("\u{00A0}AHORROS\u{2003}", AccountType::Savings))->toBeTrue()
        ->and(fn () => $service->create("\r\nahorros\t", AccountType::Savings, money('0')))
        ->toThrow(FinanceException::class, AccountService::DUPLICATE_NAME_MESSAGE);
});

it('lets the account index catch a name with tab and newline at the edges when the pre-check loses a race', function () {
    makeAccount('Ahorros', AccountType::Savings);
    $owner = Owner::requireId();

    // The index alone does not strip a tab: a raw row with one is a different name.
    DB::transaction(fn () => Account::create([
        'user_id' => $owner, 'name' => "\tAhorros", 'type' => 'cash', 'opening_balance_cents' => 0, 'counts_as_available' => true,
    ]));
    DB::transaction(fn () => Account::create([
        'user_id' => $owner, 'name' => 'Ahorros', 'type' => 'cash', 'opening_balance_cents' => 0, 'counts_as_available' => true,
    ]));

    // The service strips it first, so the index fires for the same name.
    $service = new class(app(CardBillingService::class)) extends AccountService
    {
        public function nameTaken(string $name, AccountType $type, ?int $exceptId = null): bool
        {
            return false;
        }
    };

    expect(fn () => $service->create("\tahorros\n", AccountType::Savings, money('0')))
        ->toThrow(FinanceException::class, AccountService::DUPLICATE_NAME_MESSAGE)
        ->and(Account::where('type', 'savings')->count())->toBe(1);
});

it('stores category names without tabs, newlines or Unicode spaces at the edges', function () {
    $service = app(CategoryService::class);

    $parent = $service->create("\tHogar\n", CategoryKind::Expense);
    $child = $service->create("\u{00A0}Luz\r\n", CategoryKind::Expense, $parent);
    $service->rename($child, "\n Agua\t\u{3000}");

    expect($parent->fresh()->name)->toBe('Hogar')
        ->and($child->fresh()->name)->toBe('Agua')
        ->and(fn () => $service->create("\t \n", CategoryKind::Expense))
        ->toThrow(FinanceException::class, 'El nombre de la categoría es obligatorio.');
});

it('finds a category name taken whatever whitespace surrounds it', function () {
    $service = app(CategoryService::class);
    $service->create('Hogar', CategoryKind::Expense);

    expect($service->nameTaken("\thogar\n", CategoryKind::Expense, null))->toBeTrue()
        ->and(fn () => $service->create("\u{00A0}HOGAR\r\n", CategoryKind::Expense))
        ->toThrow(FinanceException::class, CategoryService::DUPLICATE_NAME_MESSAGE);
});

it('lets the category index catch a name with tab and newline at the edges when the pre-check loses a race', function () {
    app(CategoryService::class)->create('Hogar', CategoryKind::Expense);
    $owner = Owner::requireId();

    // The index alone does not strip a tab: a raw row with one is a different name.
    DB::transaction(fn () => Category::create(['user_id' => $owner, 'name' => "\tHogar", 'kind' => 'expense', 'parent_id' => null]));

    $service = new class extends CategoryService
    {
        public function nameTaken(string $name, CategoryKind $kind, ?int $parentId, ?int $exceptId = null): bool
        {
            return false;
        }
    };

    expect(fn () => $service->create("\thogar\n", CategoryKind::Expense))
        ->toThrow(FinanceException::class, CategoryService::DUPLICATE_NAME_MESSAGE)
        ->and(Category::whereRaw('lower(btrim(name)) = ?', ['hogar'])->count())->toBe(1);
});
