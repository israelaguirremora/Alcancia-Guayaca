<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\TransactionService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return list<array{0: string, 1: string}> [month key, formatted total]
 */
function investmentHistory(): array
{
    return array_map(
        fn (array $point) => [$point['key'], $point['formatted']],
        test()->get(route('dashboard'))->inertiaProps('savings.history'),
    );
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->movements = app(TransactionService::class);
});

it('sums the active investment accounts at the close of each month', function () {
    freezeGuayaquil('2026-07-10 10:00');
    $fund = makeAccount('Fondo', AccountType::Investment, '1000');
    $bank = makeAccount('Banco', AccountType::Savings, '5000');

    // Created in the middle of the window: counts from August.
    freezeGuayaquil('2026-08-10 10:00');
    $trust = makeAccount('Fideicomiso', AccountType::Investment, '500');
    $this->movements->recordIncome($fund, null, money('100'), '2026-08-05');

    freezeGuayaquil('2026-10-03 10:00');
    $this->movements->recordTransfer($bank, $trust, money('200'), '2026-10-03');

    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs($this->user);

    expect(investmentHistory())->toBe([
        ['2026-07', '1,000.00'],
        ['2026-08', '1,600.00'],
        ['2026-09', '1,600.00'],
        ['2026-10', '1,800.00'],
        ['2026-11', '1,800.00'],
        ['2026-12', '1,800.00'],
    ]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('savings.history.0.label', 'Jul 2026')
        ->where('savings.history.0.long_label', 'Julio de 2026')
        ->where('savings.history.5.value', 1800)
        ->where('savings.total_formatted', '1,800.00'));
});

it('shows only the last 6 months when the accounts are older', function () {
    freezeGuayaquil('2026-01-15 10:00');
    makeAccount('Fondo', AccountType::Investment, '100');

    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs($this->user);

    expect(array_column(investmentHistory(), 0))->toBe(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12']);
});

it('has a single point when there is one month of history', function () {
    freezeGuayaquil('2026-12-01 09:00');
    makeAccount('Fondo', AccountType::Investment, '250');

    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs($this->user);

    expect(investmentHistory())->toBe([['2026-12', '250.00']]);
});

it('puts each movement in the month of its date across a month end', function () {
    freezeGuayaquil('2026-10-01 10:00');
    $fund = makeAccount('Fondo', AccountType::Investment, '0');

    freezeGuayaquil('2026-11-01 10:00');
    $this->movements->recordIncome($fund, null, money('50'), '2026-10-31');
    $this->movements->recordIncome($fund, null, money('25'), '2026-11-01');

    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs($this->user);

    expect(investmentHistory())->toBe([
        ['2026-10', '50.00'],
        ['2026-11', '75.00'],
        ['2026-12', '75.00'],
    ]);
});

it('excludes archived investment accounts', function () {
    freezeGuayaquil('2026-10-01 10:00');
    makeAccount('Fondo', AccountType::Investment, '100');
    $old = makeAccount('Viejo', AccountType::Investment, '900');

    freezeGuayaquil('2026-12-02 10:00');
    app(AccountService::class)->archive($old);
    $this->actingAs($this->user);

    expect(investmentHistory())->toBe([
        ['2026-10', '100.00'],
        ['2026-11', '100.00'],
        ['2026-12', '100.00'],
    ]);
});

it('has no history without investment accounts', function () {
    freezeGuayaquil('2026-12-02 10:00');
    makeAccount('Banco', AccountType::Savings, '100');
    $this->actingAs($this->user);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('savings.accounts', 0)
        ->has('savings.history', 0));
});

it('decides the creation month in America/Guayaquil', function () {
    // 2026-07-01 03:00 UTC is still June 30 in Guayaquil.
    $this->travelTo(CarbonImmutable::parse('2026-07-01 03:00', 'UTC'));
    makeAccount('Fondo', AccountType::Investment, '10');

    freezeGuayaquil('2026-08-02 10:00');
    $this->actingAs($this->user);

    expect(array_column(investmentHistory(), 0))->toBe(['2026-06', '2026-07', '2026-08']);
});
