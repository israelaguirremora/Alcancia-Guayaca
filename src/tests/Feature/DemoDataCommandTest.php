<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\Money;
use App\Finance\OccurrenceStatus;
use App\Finance\ScheduledPaymentService;
use App\Finance\TransactionType;
use App\Models\Account;
use App\Models\CardBillingRule;
use App\Models\Category;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use App\Models\User;

/**
 * Run `demo:sembrar` for $this->user (the authenticated owner of the test).
 */
function seedDemo(): void
{
    test()->artisan('demo:sembrar', ['correo' => test()->user->email])->assertSuccessful();
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('refuses to run outside the local environment', function () {
    expect(app()->environment())->toBe('testing');

    $this->artisan('demo:sembrar', ['correo' => $this->user->email])
        ->expectsOutputToContain('demo:sembrar solo se ejecuta en el entorno local (entorno actual: testing).')
        ->assertFailed();

    expect(Account::count())->toBe(0);
});

it('requires an existing user', function () {
    $this->app['env'] = 'local';

    $this->artisan('demo:sembrar', ['correo' => 'nadie@example.com'])
        ->expectsOutputToContain('No existe un usuario con el correo nadie@example.com.')
        ->assertFailed();
});

it('gives the demo data only to the given user', function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->app['env'] = 'local';
    $other = User::factory()->create();

    seedDemo();

    expect(Account::acrossAllUsers()->where('user_id', $other->id)->count())->toBe(0)
        ->and(PaymentTemplate::acrossAllUsers()->where('user_id', $other->id)->count())->toBe(0)
        ->and(Account::count())->toBe(5);

    // Idempotent per user: the other user can still get its own copy.
    $this->artisan('demo:sembrar', ['correo' => $other->email])->assertSuccessful();

    expect(Account::acrossAllUsers()->where('user_id', $other->id)->count())->toBe(5)
        ->and(Account::count())->toBe(5);
});

it('creates the demo data once and is idempotent', function (string $today) {
    freezeGuayaquil($today);
    $this->app['env'] = 'local';

    seedDemo();

    $counts = fn () => [Account::count(), Category::count(), CardBillingRule::count(), Transaction::withTrashed()->count(), PaymentTemplate::count(), PaymentOccurrence::count()];
    // 9 categories and 33 movements: the demo card payment carries a fee
    // (its own expense row, in the catalog category «Comisiones bancarias»).
    expect($counts())->toBe([5, 9, 1, 33, 7, 2])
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

    seedDemo();

    expect($counts())->toBe([5, 9, 1, 33, 7, 2]);
})->with([
    'end of month' => ['2026-11-29 10:00'],
    'first day after a short month' => ['2027-03-01 08:00'],
]);

it('has an overdue demo occurrence unless today is the first of the month', function (string $today, string $status) {
    freezeGuayaquil($today);
    $this->app['env'] = 'local';

    seedDemo();

    $internet = PaymentTemplate::where('name', 'Demo Internet')->sole();

    expect(app(ScheduledPaymentService::class)->occurrence($internet, now('America/Guayaquil')->startOfMonth())->status->value)->toBe($status);
})->with([
    'mid month' => ['2026-12-02 10:00', 'overdue'],
    'first day' => ['2027-03-01 08:00', 'pending'],
]);

it('creates the scheduled payments when the demo accounts already exist', function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->app['env'] = 'local';
    seedDemo();
    PaymentOccurrence::query()->delete();
    PaymentTemplate::query()->delete();
    Transaction::where('note', 'Demo pago del agua')->forceDelete();

    seedDemo();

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

    $this->artisan('demo:sembrar', ['correo' => $this->user->email])
        ->expectsOutputToContain('Falta la cuenta de demostración «Demo Ahorros»')
        ->assertFailed();

    expect(PaymentTemplate::count())->toBe(0);
});

it('says the demo accounts are archived instead of missing, and unarchives nothing', function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->app['env'] = 'local';
    seedDemo();
    PaymentOccurrence::query()->delete();
    PaymentTemplate::query()->delete();
    Transaction::ofType(TransactionType::Refund)->forceDelete();
    Account::where('name', 'like', 'Demo %')->get()->each(fn (Account $account) => app(AccountService::class)->archive($account));

    $this->artisan('demo:sembrar', ['correo' => $this->user->email])
        ->expectsOutputToContain('La cuenta de demostración «Demo Ahorros» está archivada')
        ->doesntExpectOutputToContain('Falta la cuenta')
        ->assertFailed();

    expect(PaymentTemplate::count())->toBe(0)
        ->and(Account::active()->where('name', 'like', 'Demo %')->count())->toBe(0);
});

it('creates a partial refund and a refund that spans months, once', function (string $today, string $marketMonth, string $cinemaRefundOn) {
    freezeGuayaquil($today);
    $this->app['env'] = 'local';

    seedDemo();

    $refunds = Transaction::ofType(TransactionType::Refund)->with('refundOf', 'account')->orderBy('id')->get();
    [$partial, $spanning] = $refunds->all();

    expect($refunds)->toHaveCount(2)
        ->and($partial->note)->toBe('Demo reembolso parcial del mercado')
        ->and($partial->amount_cents)->toBe(2000)
        ->and($partial->account->name)->toBe('Demo Efectivo')
        ->and($partial->refundOf->note)->toBe('Demo mercado')
        ->and($partial->refundOf->occurred_on->format('Y-m'))->toBe($marketMonth)
        ->and($partial->refundOf->amount_cents - $partial->amount_cents)->toBeGreaterThan(0)
        ->and($spanning->note)->toBe('Demo reembolso del cine')
        ->and($spanning->account->name)->toBe('Demo Tarjeta')
        ->and($spanning->amount_cents)->toBe($spanning->refundOf->amount_cents)
        ->and($spanning->occurred_on->toDateString())->toBe($cinemaRefundOn)
        ->and($spanning->refundOf->occurred_on->format('Y-m'))->not->toBe($spanning->occurred_on->format('Y-m'));

    $this->artisan('demo:sembrar', ['correo' => $this->user->email])
        ->expectsOutputToContain('Ya existen reembolsos «Demo …»: no se crean reembolsos.')
        ->assertSuccessful();

    expect(Transaction::ofType(TransactionType::Refund)->count())->toBe(2);
})->with([
    'mid month' => ['2026-12-02 10:00', '2026-12', '2026-11-02'],
    'first day after a short month' => ['2027-03-01 08:00', '2027-03', '2027-02-02'],
]);

it('aborts the refunds block when the demo expenses are missing', function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->app['env'] = 'local';
    seedDemo();
    Transaction::ofType(TransactionType::Refund)->forceDelete();
    Transaction::where('note', 'Demo cine')->forceDelete();

    $this->artisan('demo:sembrar', ['correo' => $this->user->email])
        ->expectsOutputToContain('Falta el gasto de demostración «Demo cine». No se crearon reembolsos.')
        ->assertFailed();

    expect(Transaction::ofType(TransactionType::Refund)->count())->toBe(0);
});
