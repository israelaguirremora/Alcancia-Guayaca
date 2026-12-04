<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\PaymentInput;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Refunds on the dashboard: «Gastos por mes y naturaleza» is net of refunds,
| grouped by the ORIGINAL expense's month and nature. Months on display:
| October, November and December 2026.
*/

beforeEach(function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs(User::factory()->create());
    $this->movements = app(TransactionService::class);
    $this->bank = makeAccount('Banco', AccountType::Savings, '1000');
});

/**
 * Value of one nature series in one month (0 = October, 2 = December).
 *
 * @param  array<string, mixed>  $expenses
 */
function natureValue(array $expenses, string $key, int $month): string
{
    return collect($expenses['series'])->firstWhere('key', $key)['values'][$month]['formatted'];
}

it('lowers the month of the original expense, not the month of the refund', function () {
    $dinner = $this->movements->recordExpense($this->bank, null, money('100'), '2026-10-20', Nature::Want);
    $this->movements->recordExpense($this->bank, null, money('15'), '2026-11-03', Nature::Want);
    $this->movements->recordRefund($dinner, $this->bank, money('30'), '2026-11-05');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('expenses', function ($expenses) {
            $expenses = collect($expenses)->toArray();

            return natureValue($expenses, 'want', 0) === '70.00'
                && natureValue($expenses, 'want', 1) === '15.00'
                && natureValue($expenses, 'want', 2) === '0.00'
                && $expenses['totals'][0]['formatted'] === '70.00'
                && $expenses['totals'][0]['value'] === 70
                && $expenses['totals'][1]['formatted'] === '15.00';
        }));
});

it('lowers only the nature of the original expense', function () {
    $needed = $this->movements->recordExpense($this->bank, null, money('50'), '2026-11-10', Nature::Necessary);
    $this->movements->recordExpense($this->bank, null, money('20'), '2026-11-10', Nature::Want);
    $card = makeCard('Visa');
    $this->movements->recordRefund($needed, $card, money('20'), '2026-12-01');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('expenses', function ($expenses) {
            $expenses = collect($expenses)->toArray();

            return natureValue($expenses, 'necessary', 1) === '30.00'
                && natureValue($expenses, 'want', 1) === '20.00'
                && natureValue($expenses, 'necessary', 2) === '0.00'
                && $expenses['totals'][1]['formatted'] === '50.00';
        }));
});

it('takes the refund of an expense without nature from «Sin clasificar» and never goes below zero', function () {
    $loose = $this->movements->recordExpense($this->bank, null, money('40'), '2026-11-12', null);
    $this->movements->recordRefund($loose, $this->bank, money('25'), '2026-11-13');
    $this->movements->recordRefund($loose, $this->bank, money('15'), '2026-11-14');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('expenses.has_data', true)
        ->where('expenses.series.3.key', 'unclassified')
        ->where('expenses.series.3.label', 'Sin clasificar')
        ->where('expenses.series.3.values.1.formatted', '0.00')
        ->where('expenses.series.3.values.1.value', 0)
        ->where('expenses.totals.1.formatted', '0.00'));
});

it('ignores deleted refunds and refunds of expenses outside the months shown', function () {
    $old = $this->movements->recordExpense($this->bank, null, money('80'), '2026-09-30', Nature::Want);
    $this->movements->recordRefund($old, $this->bank, money('80'), '2026-10-02');
    $recent = $this->movements->recordExpense($this->bank, null, money('10'), '2026-11-01', Nature::Want);
    $this->movements->delete($this->movements->recordRefund($recent, $this->bank, money('10'), '2026-11-02'));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('expenses.totals.0.formatted', '0.00')
        ->where('expenses.totals.1.formatted', '10.00'));
});

it('never counts a refund as income', function () {
    $income = makeCategory('Reembolsos', CategoryKind::Income);
    $this->movements->recordIncome($this->bank, $income, money('200'), '2026-11-15');
    $expense = $this->movements->recordExpense($this->bank, null, money('60'), '2026-11-16', Nature::Want);
    $this->movements->recordRefund($expense, $this->bank, money('60'), '2026-11-17');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('income.totals.1.formatted', '200.00')
        ->where('income.totals.2.formatted', '0.00'));
});

it('includes a refund to an investment account in its balance and its history', function () {
    freezeGuayaquil('2026-10-01 09:00');
    $fund = makeAccount('Fondo', AccountType::Investment, '100');
    freezeGuayaquil('2026-12-02 10:00');

    $expense = $this->movements->recordExpense($this->bank, null, money('50'), '2026-10-10', Nature::Want);
    $this->movements->recordRefund($expense, $fund, money('50'), '2026-11-10');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('savings.total_formatted', '150.00')
        ->where('savings.history', fn ($history) => collect($history)->pluck('formatted')->all() === ['100.00', '150.00', '150.00']));

    $this->get(route('accounts.index'))->assertInertia(fn (Assert $page) => $page
        ->where('accounts', fn ($accounts) => collect($accounts)->firstWhere('name', 'Fondo')['balance_formatted'] === '150.00'));
});

it('keeps comparing scheduled payments against the gross expense amount', function () {
    $template = app(ScheduledPaymentService::class)->create(new TemplateData(
        name: 'Luz', kind: 'expense', recurrence: 'monthly', startsOn: '2026-12-01', dayFrom: 1, dayTo: 1,
        durationValue: null, durationUnit: null, amountMode: 'range', amountMin: Money::parse('40'), amountMax: Money::parse('50'),
        account: $this->bank, nature: Nature::Necessary->value,
    ));
    $payment = app(ScheduledPaymentService::class)->pay($template, '2026-12-01', new PaymentInput(money('55'), '2026-12-01', account: $this->bank, nature: Nature::Necessary));
    $this->movements->recordRefund($payment->transaction, $this->bank, money('10'), '2026-12-02');

    $this->get(route('scheduled.index'))->assertInertia(fn (Assert $page) => $page
        ->where('history.0.amount_label', '55.00')
        ->where('history.0.verdict', 'Pagaste 55.00: 5.00 por encima del máximo (50.00).'));
});
