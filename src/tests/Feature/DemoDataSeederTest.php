<?php

use App\Finance\BalanceService;
use App\Models\Account;
use App\Models\CardBillingRule;
use App\Models\Category;
use App\Models\Transaction;
use Database\Seeders\DemoDataSeeder;

it('refuses to run outside the local environment', function () {
    expect(app()->environment())->toBe('testing');

    expect(fn () => $this->seed(DemoDataSeeder::class))
        ->toThrow(RuntimeException::class, 'DemoDataSeeder solo se ejecuta en el entorno local (entorno actual: testing).');

    expect(Account::count())->toBe(0);
});

it('creates the demo data once and is idempotent', function (string $today) {
    freezeGuayaquil($today);
    $this->app['env'] = 'local';

    $this->seed(DemoDataSeeder::class);

    $counts = fn () => [Account::count(), Category::count(), CardBillingRule::count(), Transaction::withTrashed()->count()];
    expect($counts())->toBe([5, 8, 1, 29])
        ->and(Account::where('name', 'not like', 'Demo %')->count())->toBe(0);

    $card = Account::where('name', 'Demo Tarjeta')->sole();
    $rule = $card->billingRules()->sole();
    expect([$rule->cutoff_day, $rule->payment_due_day, $rule->alert_days_before])->toBe([4, 19, 5]);

    // No negative balances on accounts that do not allow them; no future dates.
    $balances = app(BalanceService::class)->balancesCents(Account::all());
    foreach (Account::all() as $account) {
        if (! $account->isCreditCard() && ! $account->type->allowsNegativeBalance()) {
            expect($balances[$account->id])->toBeGreaterThanOrEqual(0);
        }
    }
    expect(Transaction::where('occurred_on', '>', now('America/Guayaquil')->toDateString())->count())->toBe(0);

    $this->seed(DemoDataSeeder::class);

    expect($counts())->toBe([5, 8, 1, 29]);
})->with([
    'end of month' => ['2026-11-29 10:00'],
    'first day after a short month' => ['2027-03-01 08:00'],
]);
