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
            ->where('alerts.0.title', 'Agua: vencido hace 22 días')
            ->where('alerts.0.message', 'Fecha límite 10 de noviembre de 2026. Monto 45.00. Regístralo u omítelo en Pagos programados.')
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

// --- Rule (c): advance alerts (alert_days_before) ---

it('alerts from N days before the due date, today included, by date', function () {
    // Today is December 2: due in 4, 3, 2, 1 and 0 days.
    foreach ([6, 5, 4, 3, 2] as $day) {
        dashboardTemplate("Pago {$day}", $day, ['startsOn' => '2026-12-01']);
    }

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('alerts', 4)
            ->where('alerts.0.title', 'Pago 2 vence hoy')
            ->where('alerts.0.level', 'warning')
            ->where('alerts.1.title', 'Pago 3 vence mañana')
            ->where('alerts.2.title', 'Pago 4 vence en 2 días (4 de diciembre de 2026)')
            ->where('alerts.3.title', 'Pago 5 vence en 3 días (5 de diciembre de 2026)')
            ->where('alerts.3.message', 'Fecha límite 5 de diciembre de 2026. Monto 45.00.'));
});

it('only alerts on the due date or later with N = 0', function () {
    dashboardTemplate('Hoy', 2, ['startsOn' => '2026-12-01', 'alertDaysBefore' => 0]);
    dashboardTemplate('Mañana', 3, ['startsOn' => '2026-12-01', 'alertDaysBefore' => 0]);

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('alerts', 1)
            ->where('alerts.0.title', 'Hoy vence hoy'));
});

it('puts overdue occurrences first, oldest first, with the singular', function () {
    dashboardTemplate('Ayer', 1, ['startsOn' => '2026-12-01']);
    dashboardTemplate('Pronto', 3, ['startsOn' => '2026-12-01']);
    dashboardTemplate('Viejo', 20);

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('alerts', 3)
            ->where('alerts.0.title', 'Viejo: vencido hace 12 días')
            ->where('alerts.0.level', 'danger')
            ->where('alerts.1.title', 'Ayer: vencido hace 1 día')
            ->where('alerts.2.title', 'Pronto vence mañana'));
});

it('gives no advance alert for an income', function () {
    dashboardTemplate('Quincena', 3, ['kind' => 'income', 'startsOn' => '2026-12-01', 'dayFrom' => 1, 'dayTo' => 3]);

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('alerts', 0));
});

it('uses the adjusted due date of an occurrence', function () {
    $template = dashboardTemplate('Agua', 20, ['startsOn' => '2026-12-01']);
    app(ScheduledPaymentService::class)->adjust($template, '2026-12-01', '2026-12-03', Money::parse('45'));

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('alerts', 1)
            ->where('alerts.0.title', 'Agua vence mañana'));
});

it('does not alert on archived templates or paid or skipped occurrences due soon', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    $service = app(ScheduledPaymentService::class);
    $service->archive(dashboardTemplate('Archivada', 3, ['startsOn' => '2026-12-01']));
    $paid = dashboardTemplate('Pagada', 3, ['startsOn' => '2026-12-01']);
    $skipped = dashboardTemplate('Omitida', 3, ['startsOn' => '2026-12-01']);

    freezeGuayaquil('2026-12-02 10:00');
    $service->pay($paid, '2026-12-01', new PaymentInput(money('45'), '2026-12-02', account: $bank, nature: Nature::Necessary));
    $service->skip($skipped, '2026-12-01');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('alerts', 0));
});

// --- Paying from "Pagos próximos" ---

it('gives each occurrence what the payment modal needs, and cards nothing to pay', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    makeCard('Visa', '10', 25, 10, 3);
    $template = dashboardTemplate('Universidad', 5, ['startsOn' => '2026-12-01', 'account' => $bank, 'nature' => 'necessary']);

    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('payments.0.type', 'occurrence')
            ->where('payments.0.kind', 'expense')
            ->where('payments.0.template_id', $template->id)
            ->where('payments.0.period', '2026-12')
            ->where('payments.0.pay.title', 'Registrar pago: Universidad')
            ->where('payments.0.pay.amount_hint', 'Monto esperado: 45.00.')
            ->where('payments.0.pay.values.type', 'expense')
            ->where('payments.0.pay.values.amount', '45.00')
            ->where('payments.0.pay.values.account_id', $bank->id)
            ->where('payments.0.pay.values.nature', 'necessary')
            ->where('payments.0.pay.values.occurred_on', '2026-12-02')
            ->where('payments.1.type', 'card')
            ->missing('payments.1.pay')
            ->missing('payments.1.template_id'));
});

it('pays an occurrence from the dashboard data through scheduled.occurrences.pay', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '500');
    $template = dashboardTemplate('Universidad', 5, ['startsOn' => '2026-12-01', 'account' => $bank, 'nature' => 'necessary']);

    freezeGuayaquil('2026-12-02 10:00');

    $pay = $this->get(route('dashboard'))->inertiaProps('payments.0');

    $this->post(route('scheduled.occurrences.pay', ['template' => $pay['template_id'], 'period' => $pay['period']]), $pay['pay']['values'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pago registrado. Pagaste 45.00: igual al monto esperado.']);

    expect(app(ScheduledPaymentService::class)->occurrence($template, '2026-12-01')->status->value)->toBe('paid');
});
