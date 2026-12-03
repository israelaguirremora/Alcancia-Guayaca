<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Models\Account;
use App\Models\CardBillingRule;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeGuayaquil('2026-11-29 10:00');
    $this->movements = app(TransactionService::class);
    $this->actingAs(User::factory()->create());
});

it('aggregates expenses of the last three months stacked by nature', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '1000');
    $card = makeCard('Visa');

    $this->movements->recordExpense($bank, null, money('99'), '2026-08-31', Nature::Necessary); // too old
    $this->movements->recordExpense($bank, null, money('10'), '2026-09-01', Nature::Necessary);
    $this->movements->recordExpense($bank, null, money('5.5'), '2026-10-31', Nature::Want);
    $this->movements->recordExpense($card, null, money('20'), '2026-11-01', Nature::Necessary); // card purchase
    $this->movements->recordExpense($bank, null, money('2.25'), '2026-11-29', Nature::Unforeseen);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('months.0.key', '2026-09')
            ->where('months.2.key', '2026-11')
            ->where('months.2.label', 'Nov 2026')
            ->has('expenses.series', 3)
            ->where('expenses.series.0.key', 'necessary')
            ->where('expenses.series.0.values.0.formatted', '10.00')
            ->where('expenses.series.0.values.2.formatted', '20.00')
            ->where('expenses.series.0.values.2.value', 20)
            ->where('expenses.series.1.key', 'want')
            ->where('expenses.series.1.values.1.formatted', '5.50')
            ->where('expenses.series.2.values.2.formatted', '2.25')
            ->where('expenses.totals.0.formatted', '10.00')
            ->where('expenses.totals.2.formatted', '22.25')
            ->where('expenses.has_data', true));
});

it('adds the "Sin clasificar" series only when there are expenses without nature', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '100');

    $this->movements->recordExpense($bank, null, money('3'), '2026-11-10', Nature::Want);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->has('expenses.series', 3));

    $this->movements->recordExpense($bank, null, money('4'), '2026-10-10');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('expenses.series', 4)
            ->where('expenses.series.3.key', 'unclassified')
            ->where('expenses.series.3.label', 'Sin clasificar')
            ->where('expenses.series.3.values.1.formatted', '4.00'));
});

it('excludes transfers and deleted movements, and totals income per month', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    $cash = makeAccount('Efectivo', AccountType::Cash);
    $card = makeCard('Visa', '100');

    $this->movements->recordTransfer($bank, $card, money('100'), '2026-11-05'); // card payment
    $this->movements->recordTransfer($bank, $cash, money('30'), '2026-11-06');
    $deleted = $this->movements->recordExpense($bank, null, money('50'), '2026-11-07', Nature::Want);
    $this->movements->delete($deleted);
    $deletedIncome = $this->movements->recordIncome($bank, null, money('70'), '2026-11-08');
    $this->movements->delete($deletedIncome);

    $this->movements->recordIncome($bank, null, money('1200'), '2026-10-15');
    $this->movements->recordIncome($cash, null, money('0.75'), '2026-11-28');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('expenses.has_data', false)
            ->where('expenses.totals.2.formatted', '0.00')
            ->where('income.has_data', true)
            ->where('income.totals.0.formatted', '0.00')
            ->where('income.totals.1.formatted', '1,200.00')
            ->where('income.totals.1.value', 1200)
            ->where('income.totals.2.formatted', '0.75'));
});

it('lists upcoming card payments by date with the current debt', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '100');
    $late = makeCard('Amex', '40', paymentDueDay: 20); // 2026-12-20
    $soon = makeCard('Visa', '15.5', paymentDueDay: 3); // 2026-12-03
    $noRules = makeCard('Sin reglas');
    CardBillingRule::where('account_id', $noRules->id)->delete();
    $archived = makeCard('Archivada', '9', paymentDueDay: 1);
    app(AccountService::class)->archive($archived);

    $this->movements->recordExpense($soon, null, money('4.5'), '2026-11-20', Nature::Want);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments', 3)
            ->where('payments.0.name', 'Visa')
            ->where('payments.0.due_date', '2026-12-03')
            ->where('payments.0.days', 4)
            ->where('payments.0.days_label', 'Vence en 4 días')
            ->where('payments.0.debt_label', 'Deuda actual')
            ->where('payments.0.debt_formatted', '20.00')
            ->where('payments.1.name', 'Amex')
            ->where('payments.1.due_date', '2026-12-20')
            ->where('payments.2.name', 'Sin reglas')
            ->where('payments.2.has_rule', false)
            ->where('payments.2.due_date', null));
});

it('marks cards without debt as having no pending payment, after the ones with debt', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    $paid = makeCard('Al día', '30', paymentDueDay: 1); // 2026-12-01, soonest date
    makeCard('Con deuda', '10', paymentDueDay: 20); // 2026-12-20
    $this->movements->recordTransfer($bank, $paid, money('45'), '2026-11-20'); // 15.00 in favour

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('payments.0.name', 'Con deuda')
            ->where('payments.0.has_debt', true)
            ->where('payments.1.name', 'Al día')
            ->where('payments.1.has_debt', false)
            ->where('payments.1.debt_label', 'Saldo a favor')
            ->where('payments.1.debt_formatted', '15.00')
            ->has('alerts', 0));
});

it('moves a day-31 payment to the last day of a short month', function () {
    freezeGuayaquil('2027-02-10 09:00');
    makeCard('Visa', '10', paymentDueDay: 31);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('payments.0.due_date', '2027-02-28')
            ->where('payments.0.days', 18));
});

it('alerts on card payments within the alert window, including the exact edge and today', function () {
    makeCard('Borde', '10', paymentDueDay: 4, alertDaysBefore: 5); // 5 days: alert
    makeCard('Fuera', '10', paymentDueDay: 5, alertDaysBefore: 5); // 6 days: no alert
    makeCard('Hoy', '10', paymentDueDay: 29, alertDaysBefore: 0); // today: alert
    makeCard('Sin deuda', '0', paymentDueDay: 29, alertDaysBefore: 5); // no debt: no alert
    $archived = makeCard('Archivada', '10', paymentDueDay: 29, alertDaysBefore: 5);
    app(AccountService::class)->archive($archived);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('alerts', 2)
            ->where('alerts.0.level', 'warning')
            ->where('alerts.0.title', 'Pago de Borde: vence en 5 días')
            ->where('alerts.0.message', 'Fecha límite 4 de diciembre de 2026. Deuda actual 10.00.')
            ->where('alerts.1.title', 'Pago de Hoy: vence hoy'));
});

it('alerts on available non-card accounts with a negative balance only', function () {
    makeAccount('Corriente', AccountType::Checking, '-12.3');
    makeAccount('Positiva', AccountType::Savings, '5');
    // Not available. A negative opening balance on an investment account can
    // only come from data created before the rule, so it is inserted directly.
    Account::create(['name' => 'Inversión', 'type' => AccountType::Investment, 'opening_balance_cents' => -100, 'counts_as_available' => false]);
    $archived = makeAccount('Archivada', AccountType::Checking, '-3');
    app(AccountService::class)->archive($archived);
    $notAvailable = app(AccountService::class)->create('Apartada', AccountType::Checking, money('0'), false);
    $this->movements->recordExpense($notAvailable, null, money('8'), '2026-11-01', Nature::Want);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('alerts', 1)
            ->where('alerts.0.level', 'danger')
            ->where('alerts.0.title', 'Saldo negativo en Corriente')
            ->where('alerts.0.message', 'Saldo -12.30.'));
});

it('shows active investment accounts with their computed balance and total', function () {
    $fund = makeAccount('Fideicomiso', AccountType::Investment, '1000');
    makeAccount('Póliza', AccountType::Investment, '250.5');
    $archived = makeAccount('Vieja', AccountType::Investment, '999');
    app(AccountService::class)->archive($archived);
    makeAccount('Banco', AccountType::Savings, '77');

    $this->movements->recordIncome($fund, null, money('12.25'), '2026-11-15');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('savings.accounts', 2)
            ->where('savings.accounts.0.name', 'Fideicomiso')
            ->where('savings.accounts.0.balance_formatted', '1,012.25')
            ->where('savings.accounts.1.balance_formatted', '250.50')
            ->where('savings.total_formatted', '1,262.75'));
});

it('redirects guests to login', function () {
    auth()->logout();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
});
