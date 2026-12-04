<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\Money;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Laravel\Fortify\FortifyServiceProvider;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
| Finance helpers (feature tests run against alcancia_guayaca_test).
*/

function freezeGuayaquil(string $dateTime): void
{
    test()->travelTo(CarbonImmutable::parse($dateTime, 'America/Guayaquil'));
}

/**
 * Domain rows always have an owner: when no user is authenticated yet, act
 * as the test's first user (creating one if needed). Tests that need several
 * users or a guest authenticate or log out explicitly.
 */
function ensureOwner(): User
{
    if (auth()->check()) {
        return auth()->user();
    }

    $user = User::query()->orderBy('id')->first() ?? User::factory()->create();
    test()->actingAs($user);

    return $user;
}

function makeAccount(string $name = 'Banco', AccountType $type = AccountType::Savings, string $opening = '0'): Account
{
    ensureOwner();

    return app(AccountService::class)->create($name, $type, Money::parseSigned($opening));
}

function makeCard(string $name = 'Tarjeta', string $debt = '0', int $cutoffDay = 15, int $paymentDueDay = 5, int $alertDaysBefore = 5): Account
{
    ensureOwner();

    return app(AccountService::class)->create(
        $name, AccountType::CreditCard, Money::parse($debt), null, $cutoffDay, $paymentDueDay, $alertDaysBefore,
    );
}

function makeCategory(string $name, CategoryKind $kind): Category
{
    ensureOwner();

    return app(CategoryService::class)->create($name, $kind);
}

function balanceOf(Account $account): int
{
    return app(BalanceService::class)->balanceCents($account);
}

function money(string $amount): Money
{
    return Money::parse($amount);
}

/**
 * Turn on password reset by email for the current test: set the flag, add
 * the Fortify feature and register Fortify's routes again (they are
 * registered at boot, when the flag was still off).
 */
function enablePasswordReset(): void
{
    config(['auth.password_reset_enabled' => true]);
    config(['fortify.features' => [...config('fortify.features', []), Features::resetPasswords()]]);

    $provider = app()->getProvider(FortifyServiceProvider::class);
    (fn () => $this->configureRoutes())->call($provider);

    app('router')->getRoutes()->refreshNameLookups();
    app('router')->getRoutes()->refreshActionLookups();
}
