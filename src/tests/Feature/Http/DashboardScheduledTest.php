<?php

use App\Finance\AccountType;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\PaymentInput;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Models\PaymentTemplate;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Monthly fixed expense of 45.00 starting this month, due on $day.
 *
 * @param  array<string, mixed>  $overrides
 */
function dashboardTemplate(string $name, int $day, array $overrides = []): PaymentTemplate
{
    return app(ScheduledPaymentService::class)->create(new TemplateData(...[
        'name' => $name,
        'kind' => 'expense',
        'recurrence' => 'monthly',
        'startsOn' => '2026-11-01',
        'dayFrom' => $day,
        'dayTo' => $day,
        'durationValue' => null,
        'durationUnit' => null,
        'amountMode' => 'fixed',
        'amountMin' => Money::parse('45'),
        'amountMax' => null,
        ...$overrides,
    ]));
}

beforeEach(function () {
    // Templates start in November; the dashboard is read on December 2.
    freezeGuayaquil('2026-11-01 10:00');
    $this->actingAs(User::factory()->create());
});

it('mixes card payments and scheduled occurrences by due date', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    $visa = makeCard('Visa', '0', 25, 10, 3);
    app(TransactionService::class)->recordExpense($visa, null, money('20'), '2026-11-01', Nature::Want);
    dashboardTemplate('Agua', 15, ['amountMode' => 'range', 'amountMin' => Money::parse('40'), 'amountMax' => Money::parse('50')]);
    $paid = dashboardTemplate('Internet', 5);
    app(ScheduledPaymentService::class)->pay($paid, '2026-11-01', new PaymentInput(money('45'), '2026-11-01', account: $bank, nature: Nature::Necessary));

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            // Agua Nov 15 (overdue), Internet Dec 5, Visa Dec 10, Agua Dec 15.
            ->has('payments', 4)
            ->where('payments.0.type', 'occurrence')
            ->where('payments.0.name', 'Agua')
            ->where('payments.0.status_label', 'Vencido')
            ->where('payments.0.amount_label', '40.00–50.00')
            ->where('payments.1.name', 'Internet')
            ->where('payments.1.date_label', 'Vence el 5 de diciembre')
            ->where('payments.1.amount_label', '45.00')
            ->where('payments.2.type', 'card')
            ->where('payments.2.name', 'Visa')
            ->where('payments.3.name', 'Agua')
            ->where('payments.3.due_date', '2026-12-15'));
});

it('shows at most 6 occurrences, the nearest ones', function () {
    foreach ([3, 4, 5, 6, 7, 8, 9] as $day) {
        dashboardTemplate("Pago {$day}", $day, ['startsOn' => '2026-12-01']);
    }

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments', 6)
            ->where('payments.0.name', 'Pago 3')
            ->where('payments.5.name', 'Pago 8'));
});

it('alerts on overdue expenses and unconfirmed incomes, oldest first', function () {
    dashboardTemplate('Agua', 10);
    dashboardTemplate('Quincena', 17, ['kind' => 'income', 'dayFrom' => 14, 'dayTo' => 17]);

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('alerts', 2)
            ->where('alerts.0.level', 'danger')
            ->where('alerts.0.title', 'Agua (noviembre de 2026): vencido hace 22 días (el 10 de noviembre)')
            ->where('alerts.0.message', 'Monto 45.00. Regístralo u omítelo en Pagos programados.')
            ->where('alerts.1.level', 'warning')
            ->where('alerts.1.title', 'Quincena (noviembre de 2026): sin confirmar')
            ->where('alerts.1.message', 'Se esperaba entre el 14 y el 17 de noviembre. Monto 45.00. Regístralo en Pagos programados.'));
});

it('excludes archived templates and paid or skipped occurrences', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    $service = app(ScheduledPaymentService::class);
    $service->archive(dashboardTemplate('Archivada', 10));
    $paid = dashboardTemplate('Pagada', 10, ['durationValue' => 1, 'durationUnit' => 'months']);
    $service->pay($paid, '2026-11-01', new PaymentInput(money('45'), '2026-11-01', account: $bank, nature: Nature::Necessary));
    $skipped = dashboardTemplate('Omitida', 10, ['recurrence' => 'once']);
    $service->skip($skipped, '2026-11-01');

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments', 0)
            ->has('alerts', 0));
});
