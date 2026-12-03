<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\Money;
use App\Finance\OccurrenceStatus;
use App\Finance\ScheduledPaymentService;
use App\Models\Account;
use App\Models\CardBillingRule;
use App\Models\Category;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use Database\Seeders\DemoDataSeeder;

it('refuses to run outside the local environment', function () {
    expect(app()->environment())->toBe('testing');

    expect(fn () => app(DemoDataSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'DemoDataSeeder solo se ejecuta en el entorno local (entorno actual: testing).');

    expect(Account::count())->toBe(0);
});

it('creates the demo data once and is idempotent', function (string $today) {
    freezeGuayaquil($today);
    $this->app['env'] = 'local';

    app(DemoDataSeeder::class)->run();

    $counts = fn () => [Account::count(), Category::count(), CardBillingRule::count(), Transaction::withTrashed()->count(), PaymentTemplate::count(), PaymentOccurrence::count()];
    expect($counts())->toBe([5, 8, 1, 30, 7, 2])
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

    // Scheduled payments: a paid water bill (history), a skipped contribution.
    $service = app(ScheduledPaymentService::class);
    $water = PaymentTemplate::where('name', 'Demo Agua')->sole();
    $history = $service->history();
    expect(PaymentTemplate::where('name', 'not like', 'Demo %')->count())->toBe(0)
        ->and($service->occurrence($water, now('America/Guayaquil')->startOfMonth())->status)->toBe(OccurrenceStatus::Paid)
        ->and(collect($history)->map(fn ($o) => $o->template->name.' '.$o->status->value)->sort()->values()->all())
        ->toBe(['Demo Agua paid', 'Demo Aporte skipped'])
        ->and($service->verdict(collect($history)->firstWhere('status', OccurrenceStatus::Paid))->message)
        ->toBe('Pagaste 47.30: dentro del rango (40.00–50.00).');

    app(DemoDataSeeder::class)->run();

    expect($counts())->toBe([5, 8, 1, 30, 7, 2]);
})->with([
    'end of month' => ['2026-11-29 10:00'],
    'first day after a short month' => ['2027-03-01 08:00'],
]);

it('has an overdue demo occurrence unless today is the first of the month', function (string $today, string $status) {
    freezeGuayaquil($today);
    $this->app['env'] = 'local';

    app(DemoDataSeeder::class)->run();

    $internet = PaymentTemplate::where('name', 'Demo Internet')->sole();

    expect(app(ScheduledPaymentService::class)->occurrence($internet, now('America/Guayaquil')->startOfMonth())->status->value)->toBe($status);
})->with([
    'mid month' => ['2026-12-02 10:00', 'overdue'],
    'first day' => ['2027-03-01 08:00', 'pending'],
]);

it('creates the scheduled payments when the demo accounts already exist', function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->app['env'] = 'local';
    app(DemoDataSeeder::class)->run();
    PaymentOccurrence::query()->delete();
    PaymentTemplate::query()->delete();
    Transaction::where('note', 'Demo pago del agua')->forceDelete();

    app(DemoDataSeeder::class)->run();

    expect(Account::count())->toBe(5)
        ->and(PaymentTemplate::count())->toBe(7)
        ->and(PaymentOccurrence::count())->toBe(2);
});

it('aborts the scheduled payments block when the demo accounts are missing', function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->app['env'] = 'local';
    // Another "Demo …" account makes the first block skip, but the ones the
    // templates need do not exist.
    app(AccountService::class)->create('Demo Otra', AccountType::Savings, Money::parse('10'));

    expect(fn () => app(DemoDataSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'Falta la cuenta de demostración «Demo Ahorros»');

    expect(PaymentTemplate::count())->toBe(0);
});
