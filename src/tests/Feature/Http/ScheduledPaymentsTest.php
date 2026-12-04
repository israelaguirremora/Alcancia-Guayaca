<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\OccurrenceStatus;
use App\Finance\PaymentInput;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  array<string, mixed>  $overrides
 */
function httpTemplate(array $overrides = []): PaymentTemplate
{
    return app(ScheduledPaymentService::class)->create(new TemplateData(...[
        'name' => 'Agua',
        'kind' => 'expense',
        'recurrence' => 'monthly',
        'startsOn' => '2026-12-01',
        'dayFrom' => 15,
        'dayTo' => 15,
        'durationValue' => null,
        'durationUnit' => null,
        'amountMode' => 'range',
        'amountMin' => Money::parse('40'),
        'amountMax' => Money::parse('50'),
        ...$overrides,
    ]));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function templatePayload(array $overrides = []): array
{
    return [
        'name' => 'Agua',
        'kind' => 'expense',
        'recurrence' => 'monthly',
        'starts_month' => '2026-12',
        'duration_mode' => 'permanent',
        'amount_mode' => 'range',
        'amount_min' => '40',
        'amount_max' => '50',
        'day_from' => '15',
        'day_to' => '15',
        'account_id' => null,
        'category_id' => null,
        'nature' => 'necessary',
        'alert_days_before' => '3',
        ...$overrides,
    ];
}

beforeEach(function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs(User::factory()->create());
    $this->bank = makeAccount('Banco', AccountType::Savings, '1000');
});

it('redirects guests to login on every scheduled payment route', function (string $method, string $routeName, bool $occurrence) {
    $template = httpTemplate();
    auth()->logout();

    $parameters = match (true) {
        $routeName === 'scheduled.index' || $routeName === 'scheduled.templates.store' => [],
        $occurrence => ['template' => $template, 'period' => '2026-12'],
        default => ['template' => $template],
    };

    $this->call($method, route($routeName, $parameters))->assertRedirect(route('login'));
})->with([
    ['GET', 'scheduled.index', false],
    ['POST', 'scheduled.templates.store', false],
    ['PUT', 'scheduled.templates.update', false],
    ['POST', 'scheduled.templates.archive', false],
    ['DELETE', 'scheduled.templates.destroy', false],
    ['POST', 'scheduled.occurrences.skip', true],
    ['POST', 'scheduled.occurrences.unskip', true],
    ['PUT', 'scheduled.occurrences.adjust', true],
    ['POST', 'scheduled.occurrences.pay', true],
]);

it('shows pending occurrences, templates and history formatted by the server', function () {
    $water = httpTemplate(['account' => $this->bank, 'nature' => 'necessary']);
    httpTemplate(['name' => 'Sueldo', 'kind' => 'income', 'dayFrom' => 29, 'dayTo' => 31, 'amountMode' => 'fixed', 'amountMax' => null, 'amountMin' => Money::parse('1200')]);
    httpTemplate(['name' => 'Curso', 'amountMode' => 'fixed', 'amountMax' => null, 'dayFrom' => 5, 'dayTo' => 5, 'durationValue' => 4, 'durationUnit' => 'months']);
    $old = httpTemplate(['name' => 'Vieja']);
    app(ScheduledPaymentService::class)->archive($old);
    app(ScheduledPaymentService::class)->pay(httpTemplate(['name' => 'Luz', 'dayFrom' => 1, 'dayTo' => 1]), '2026-12-01', new PaymentInput(Money::parse('55'), '2026-12-01', account: $this->bank, nature: Nature::Necessary));

    $this->get(route('scheduled.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('scheduled/index')
            // Luz: December paid; January starts on the horizon (today + 30 days).
            ->has('pending', 4)
            ->where('pending.0.name', 'Curso')
            ->where('pending.0.date_label', 'Vence el 5 de diciembre')
            ->where('pending.0.status_label', 'Por pagar')
            ->where('pending.1.name', 'Agua')
            ->where('pending.1.amount_label', '40.00–50.00')
            ->where('pending.1.pay.title', 'Registrar pago: Agua')
            ->where('pending.1.pay.values.amount', '')
            ->where('pending.1.pay.values.account_id', $water->account_id)
            ->where('pending.1.pay.values.nature', 'necessary')
            ->where('pending.1.pay.amount_hint', 'Monto esperado: entre 40.00 y 50.00.')
            ->where('pending.2.name', 'Sueldo')
            ->where('pending.2.date_label', 'Se espera entre el 29 y el 31 de diciembre')
            ->where('pending.2.status_label', 'Esperado')
            ->where('pending.2.pay.values.type', 'income')
            ->where('pending.2.pay.values.amount', '1200.00')
            ->where('pending.3.name', 'Luz')
            ->has('templates.active', 4)
            ->where('templates.active', fn ($rows) => collect($rows)->firstWhere('name', 'Curso')['summary'] === 'Cada mes · 4 pagos restantes, último el 5 de marzo de 2027'
                && collect($rows)->firstWhere('name', 'Agua')['summary'] === 'Cada mes · permanente'
                && collect($rows)->firstWhere('name', 'Luz')['can_delete'] === false
                && collect($rows)->firstWhere('name', 'Agua')['can_delete'] === true)
            ->has('templates.archived', 1)
            ->has('history', 1)
            ->where('history.0.name', 'Luz')
            ->where('history.0.amount_label', '55.00')
            ->where('history.0.verdict', 'Pagaste 55.00: 5.00 por encima del máximo (50.00).')
            ->where('options.current_month', '2026-12'));
});

it('labels overdue expenses and unconfirmed incomes', function () {
    freezeGuayaquil('2026-11-02 10:00');
    httpTemplate(['startsOn' => '2026-11-01', 'dayFrom' => 10, 'dayTo' => 10]);
    httpTemplate(['name' => 'Quincena', 'kind' => 'income', 'startsOn' => '2026-11-01', 'dayFrom' => 14, 'dayTo' => 17]);
    freezeGuayaquil('2026-12-02 10:00');

    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.0.name', 'Agua')
            ->where('pending.0.status', 'overdue')
            ->where('pending.0.status_label', 'Vencido')
            ->where('pending.0.date_label', 'Vencido hace 22 días (el 10 de noviembre)')
            ->where('pending.1.name', 'Quincena')
            ->where('pending.1.status_label', 'Sin confirmar')
            ->where('pending.1.date_label', 'Se esperaba entre el 14 y el 17 de noviembre'));
});

it('creates a template', function () {
    $this->post(route('scheduled.templates.store'), templatePayload(['account_id' => $this->bank->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $template = PaymentTemplate::sole();

    expect($template->starts_on->toDateString())->toBe('2026-12-01')
        ->and($template->amount_max_cents)->toBe(5000)
        ->and($template->duration_value)->toBeNull();
});

it('creates a template with a limited duration', function () {
    $this->post(route('scheduled.templates.store'), templatePayload(['duration_mode' => 'limited', 'duration_value' => '4', 'duration_unit' => 'months']))
        ->assertSessionHasNoErrors();

    expect(PaymentTemplate::sole()->duration_value)->toBe(4);
});

it('reports field errors in Spanish', function () {
    $this->post(route('scheduled.templates.store'), templatePayload([
        'name' => '',
        'amount_min' => '1,234.5',
        'duration_mode' => 'limited',
        'day_from' => '40',
    ]))->assertSessionHasErrors([
        'name' => 'El campo nombre es obligatorio.',
        'amount_min' => 'Monto inválido: "1,234.5". Usa solo números, con punto o coma para hasta 2 decimales y sin separador de miles (por ejemplo 1234.56).',
        'duration_value' => 'El campo duración es obligatorio.',
        'day_from' => 'El campo día límite debe estar entre 1 y 31.',
    ]);

    expect(PaymentTemplate::count())->toBe(0);
});

it('reports domain errors as a general form error in Spanish', function () {
    $this->post(route('scheduled.templates.store'), templatePayload(['starts_month' => '2026-11']))
        ->assertSessionHasErrors(['form' => 'El primer mes no puede ser anterior al mes actual.']);

    $this->post(route('scheduled.templates.store'), templatePayload(['kind' => 'contribution', 'nature' => null]))
        ->assertSessionHasErrors(['account_id' => 'Elige la cuenta de inversión de destino.']);
});

it('updates a template ignoring the locked fields', function () {
    $template = httpTemplate();

    $this->put(route('scheduled.templates.update', $template), templatePayload([
        'name' => 'Agua potable',
        'kind' => 'income',
        'recurrence' => 'yearly',
        'starts_month' => '2027-05',
        'amount_max' => '60',
    ]))->assertSessionHasNoErrors();

    $template->refresh();

    expect($template->name)->toBe('Agua potable')
        ->and($template->kind->value)->toBe('expense')
        ->and($template->recurrence->value)->toBe('monthly')
        ->and($template->amount_max_cents)->toBe(6000);
});

it('archives and deletes templates', function () {
    $archived = httpTemplate();
    $deleted = httpTemplate(['name' => 'Luz']);

    $this->post(route('scheduled.templates.archive', $archived))->assertSessionHasNoErrors();
    $this->delete(route('scheduled.templates.destroy', $deleted))->assertSessionHasNoErrors();

    expect($archived->refresh()->isArchived())->toBeTrue()
        ->and(PaymentTemplate::whereKey($deleted->id)->exists())->toBeFalse();
});

it('refuses to delete a template with history', function () {
    $template = httpTemplate();
    app(ScheduledPaymentService::class)->skip($template, '2026-12-01');

    $this->delete(route('scheduled.templates.destroy', $template))
        ->assertSessionHasErrors(['form' => 'La plantilla «Agua» tiene pagos u omisiones registrados: archívala en lugar de borrarla para conservar el historial.']);
});

it('skips, reactivates and adjusts an occurrence', function () {
    $template = httpTemplate();
    $occurrence = ['template' => $template, 'period' => '2026-12'];

    $this->post(route('scheduled.occurrences.skip', $occurrence), ['note' => 'Sin servicio'])->assertSessionHasNoErrors();
    expect(PaymentOccurrence::sole()->skipped_at)->not->toBeNull();

    $this->post(route('scheduled.occurrences.unskip', $occurrence))->assertSessionHasNoErrors();
    expect(PaymentOccurrence::sole()->skipped_at)->toBeNull();

    $this->put(route('scheduled.occurrences.adjust', $occurrence), ['due_on' => '2026-12-20', 'amount_min' => '45', 'amount_max' => '55', 'note' => 'Tarifa'])
        ->assertSessionHasNoErrors();

    expect(PaymentOccurrence::sole()->due_on_override->toDateString())->toBe('2026-12-20')
        ->and(PaymentOccurrence::sole()->amount_max_cents_override)->toBe(5500);
});

it('rejects adjusting with a maximum on a fixed template and a bad period', function () {
    $template = httpTemplate(['amountMode' => 'fixed', 'amountMax' => null]);

    $this->put(route('scheduled.occurrences.adjust', ['template' => $template, 'period' => '2026-12']), ['due_on' => '2026-12-20', 'amount_min' => '45', 'amount_max' => '55'])
        ->assertSessionHasErrors(['amount_max' => 'El campo monto máximo no aplica en este caso.']);

    $this->post(route('scheduled.occurrences.skip', ['template' => $template, 'period' => '2026-11']))
        ->assertSessionHasErrors(['form' => 'La plantilla «Agua» no tiene una ocurrencia en ese mes.']);

    $this->post('/pagos-programados/plantillas/'.$template->id.'/ocurrencias/2026-13/omitir')->assertNotFound();
});

it('pays an occurrence with the movement form and shows the verdict', function () {
    $category = makeCategory('Servicios', CategoryKind::Expense);
    $template = httpTemplate();

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        // The type is forced by the template kind.
        'type' => 'income',
        'amount' => '45',
        'account_id' => $this->bank->id,
        'category_id' => $category->id,
        'nature' => 'necessary',
        'occurred_on' => '2026-12-02',
        'note' => '',
    ])->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pago registrado. Pagaste 45.00: dentro del rango (40.00–50.00).']);

    $transaction = Transaction::sole();

    expect($transaction->type->value)->toBe('expense')
        ->and(PaymentOccurrence::sole()->transaction_id)->toBe($transaction->id)
        ->and(app(ScheduledPaymentService::class)->occurrence($template, '2026-12-01')->status)->toBe(OccurrenceStatus::Paid);
});

it('warns when the paid amount is out of range', function () {
    $template = httpTemplate();

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '60', 'account_id' => $this->bank->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-02',
    ])->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Pago registrado. Pagaste 60.00: 10.00 por encima del máximo (50.00).']);
});

it('pays a contribution with a transfer', function () {
    $fund = makeAccount('Fondo', AccountType::Investment);
    $template = httpTemplate(['name' => 'Aporte', 'kind' => 'contribution', 'account' => $fund, 'dayFrom' => 20, 'dayTo' => 20, 'amountMode' => 'fixed', 'amountMax' => null, 'amountMin' => Money::parse('100')]);

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '100', 'from_account_id' => $this->bank->id, 'to_account_id' => $fund->id, 'occurred_on' => '2026-12-02',
    ])->assertSessionHasNoErrors();

    expect(PaymentOccurrence::sole()->transaction->type->value)->toBe('transfer_out')
        ->and(balanceOf($fund))->toBe(10000);
});

it('rejects a payment without enough balance and saves nothing', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash, '10');
    $template = httpTemplate();

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '45', 'account_id' => $cash->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-02',
    ])->assertSessionHasErrors(['form' => 'Saldo insuficiente en «Efectivo»: saldo actual 10.00. ¿Falta registrar un ingreso?']);

    expect(Transaction::count())->toBe(0)
        ->and(PaymentOccurrence::count())->toBe(0);
});

it('applies the movement form rules when paying', function () {
    $card = makeCard('Visa');
    $template = httpTemplate(['name' => 'Sueldo', 'kind' => 'income', 'dayFrom' => 29, 'dayTo' => 31]);

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '45', 'account_id' => $card->id, 'nature' => 'want', 'occurred_on' => '2026-12-03',
    ])->assertSessionHasErrors([
        'account_id' => 'Un ingreso se deposita en una cuenta, no en una tarjeta de crédito.',
        'nature' => 'El campo naturaleza no aplica en este caso.',
        'occurred_on' => 'No se pueden registrar movimientos con fecha futura.',
    ]);
});

it('validates the alert days in Spanish and ignores them for an income', function () {
    $this->post(route('scheduled.templates.store'), templatePayload(['alert_days_before' => '31']))
        ->assertSessionHasErrors(['alert_days_before' => 'El campo avisar con anticipación (días) debe estar entre 0 y 30.']);

    $this->post(route('scheduled.templates.store'), templatePayload(['alert_days_before' => '']))
        ->assertSessionHasErrors(['alert_days_before' => 'El campo avisar con anticipación (días) es obligatorio.']);

    $this->post(route('scheduled.templates.store'), templatePayload(['kind' => 'income', 'nature' => null, 'day_from' => '14', 'day_to' => '17', 'alert_days_before' => '99']))
        ->assertSessionHasNoErrors();

    expect(PaymentTemplate::sole()->alert_days_before)->toBe(3);
});

it('copies the alert days in the template values (edit and duplicate)', function () {
    httpTemplate(['alertDaysBefore' => 9]);

    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page->where('templates.active.0.values.alert_days_before', '9'));
});

it('offers only active investment accounts as the destination of a contribution', function () {
    $fund = makeAccount('Fondo', AccountType::Investment);
    $old = makeAccount('Viejo', AccountType::Investment);
    app(\App\Finance\AccountService::class)->archive($old);
    httpTemplate(['name' => 'Aporte', 'kind' => 'contribution', 'account' => $fund, 'dayFrom' => 20, 'dayTo' => 20]);
    httpTemplate(['name' => 'Agua']);

    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.0.name', 'Agua')
            ->where('pending.0.pay.to_account_ids', null)
            ->where('pending.1.name', 'Aporte')
            ->where('pending.1.pay.to_account_ids', [$fund->id])
            ->where('pending.1.pay.values.to_account_id', $fund->id));
});

it('marks fixed amounts so the payment modal locks them', function () {
    httpTemplate(['name' => 'Fijo', 'amountMode' => 'fixed', 'amountMax' => null, 'dayFrom' => 10, 'dayTo' => 10]);
    httpTemplate(['name' => 'Rango']);

    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.0.name', 'Fijo')
            ->where('pending.0.pay.is_fixed', true)
            ->where('pending.0.pay.values.amount', '40.00')
            ->where('pending.1.name', 'Rango')
            ->where('pending.1.pay.is_fixed', false)
            ->where('pending.1.pay.values.amount', ''));
});

it('titles the payment modal by kind', function () {
    $fund = makeAccount('Fondo', AccountType::Investment);
    httpTemplate(['name' => 'Agua', 'dayFrom' => 10, 'dayTo' => 10]);
    httpTemplate(['name' => 'Sueldo', 'kind' => 'income', 'dayFrom' => 11, 'dayTo' => 12]);
    httpTemplate(['name' => 'Aporte', 'kind' => 'contribution', 'account' => $fund, 'dayFrom' => 13, 'dayTo' => 13]);

    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.0.pay.title', 'Registrar pago: Agua')
            ->where('pending.1.pay.title', 'Registrar ingreso: Sueldo')
            ->where('pending.2.pay.title', 'Registrar aporte: Aporte'));
});
