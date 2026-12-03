<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\OccurrenceStatus;
use App\Finance\PaymentInput;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Finance\Verdict;
use App\Models\Account;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;

/**
 * Template input with sensible defaults: monthly expense of 45.00 due on the 15th.
 *
 * @param  array<string, mixed>  $overrides
 */
function templateData(array $overrides = []): TemplateData
{
    $values = [
        'name' => 'Agua',
        'kind' => 'expense',
        'recurrence' => 'monthly',
        'startsOn' => '2026-12-01',
        'dayFrom' => 15,
        'dayTo' => 15,
        'durationValue' => null,
        'durationUnit' => null,
        'amountMode' => 'fixed',
        'amountMin' => Money::parse('45'),
        'amountMax' => null,
        'account' => null,
        'category' => null,
        'nature' => null,
        ...$overrides,
    ];

    return new TemplateData(...$values);
}

function expenseInput(Account $account, string $amount, string $date = '2026-12-02'): PaymentInput
{
    return new PaymentInput(Money::parse($amount), $date, account: $account, nature: Nature::Necessary);
}

beforeEach(function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->service = app(ScheduledPaymentService::class);
    $this->bank = makeAccount('Banco', AccountType::Savings, '1000');
    $this->fund = makeAccount('Fondo', AccountType::Investment, '0');
});

// --- Create ---

it('creates a template of each kind', function () {
    $expense = $this->service->create(templateData(['account' => $this->bank, 'nature' => 'necessary', 'category' => makeCategory('Servicios', CategoryKind::Expense)]));
    $income = $this->service->create(templateData(['name' => 'Sueldo', 'kind' => 'income', 'dayFrom' => 29, 'dayTo' => 31, 'amountMode' => 'range', 'amountMin' => money('900'), 'amountMax' => money('1000')]));
    $contribution = $this->service->create(templateData(['name' => 'Aporte', 'kind' => 'contribution', 'dayFrom' => 20, 'dayTo' => 20, 'account' => $this->fund, 'durationValue' => 2, 'durationUnit' => 'years']));

    expect($expense->nature)->toBe(Nature::Necessary)
        ->and($expense->starts_on->toDateString())->toBe('2026-12-01')
        ->and($income->amount_max_cents)->toBe(100000)
        ->and($contribution->account_id)->toBe($this->fund->id)
        ->and(PaymentTemplate::count())->toBe(3);
});

it('rejects an invalid template', function (array $overrides, string $message) {
    expect(fn () => $this->service->create(templateData($overrides)))
        ->toThrow(FinanceException::class, $message);

    expect(PaymentTemplate::count())->toBe(0);
})->with([
    'empty name' => [['name' => '  '], 'El nombre de la plantilla es obligatorio.'],
    'long name' => [['name' => str_repeat('a', 101)], 'no puede superar 100 caracteres'],
    'kind' => [['kind' => 'loan'], 'El tipo debe ser gasto, ingreso o aporte.'],
    'recurrence' => [['recurrence' => 'weekly'], 'La frecuencia debe ser mensual, anual o pago único.'],
    'first month in the past' => [['startsOn' => '2026-11-01'], 'El primer mes no puede ser anterior al mes actual.'],
    'first month not day 1' => [['startsOn' => '2026-12-05'], 'El primer mes debe indicarse como el día 1 del mes.'],
    'once with duration' => [['recurrence' => 'once', 'durationValue' => 2, 'durationUnit' => 'months'], 'Un pago único no lleva duración.'],
    'duration without unit' => [['durationValue' => 2], 'Indica la cantidad y la unidad de la duración'],
    'duration zero' => [['durationValue' => 0, 'durationUnit' => 'months'], 'La duración debe ser un número entre 1 y 999.'],
    'duration unit' => [['durationValue' => 2, 'durationUnit' => 'weeks'], 'La unidad de la duración debe ser días, meses o años.'],
    'day out of range' => [['dayFrom' => 32, 'dayTo' => 32], 'Los días deben estar entre 1 y 31.'],
    'expense window' => [['dayFrom' => 10, 'dayTo' => 15], 'Un gasto o un aporte tiene una sola fecha límite'],
    'income window reversed' => [['kind' => 'income', 'dayFrom' => 17, 'dayTo' => 14], 'El primer día de la ventana no puede ser posterior al último.'],
    'amount mode' => [['amountMode' => 'free'], 'El monto debe ser fijo o variable.'],
    'fixed zero' => [['amountMin' => Money::parse('0')], 'El monto debe ser mayor que cero.'],
    'fixed with max' => [['amountMax' => Money::parse('50')], 'Un monto fijo no lleva máximo.'],
    'range without max' => [['amountMode' => 'range'], 'El monto máximo debe ser mayor que el mínimo.'],
    'range max not above min' => [['amountMode' => 'range', 'amountMax' => Money::parse('45')], 'El monto máximo debe ser mayor que el mínimo.'],
    'nature on income' => [['kind' => 'income', 'nature' => 'want'], 'solo aplica a gastos'],
    'invalid nature' => [['nature' => 'luxury'], 'La naturaleza debe ser necesario, gusto o imprevisto.'],
]);

it('requires an active investment account for a contribution', function () {
    $contribution = ['kind' => 'contribution', 'name' => 'Aporte'];
    $archived = app(AccountService::class)->archive(makeAccount('Viejo', AccountType::Investment));

    expect(fn () => $this->service->create(templateData($contribution)))
        ->toThrow(FinanceException::class, 'Un aporte requiere la cuenta de inversión de destino.')
        ->and(fn () => $this->service->create(templateData([...$contribution, 'account' => $this->bank])))
        ->toThrow(FinanceException::class, 'no es de tipo Inversión')
        ->and(fn () => $this->service->create(templateData([...$contribution, 'account' => $archived])))
        ->toThrow(FinanceException::class, 'La cuenta «Viejo» está archivada.')
        ->and(fn () => $this->service->create(templateData([...$contribution, 'account' => $this->fund, 'category' => makeCategory('Ahorro', CategoryKind::Expense)])))
        ->toThrow(FinanceException::class, 'Un aporte no lleva categoría.');
});

it('rejects a card for an income and categories of the wrong kind', function () {
    $card = makeCard('Visa');

    expect(fn () => $this->service->create(templateData(['kind' => 'income', 'account' => $card])))
        ->toThrow(FinanceException::class, 'Un ingreso se deposita en una cuenta, no en una tarjeta de crédito.')
        ->and(fn () => $this->service->create(templateData(['category' => makeCategory('Sueldo', CategoryKind::Income)])))
        ->toThrow(FinanceException::class, 'no corresponde a una plantilla de tipo Gasto')
        ->and(fn () => $this->service->create(templateData(['kind' => 'income', 'category' => makeCategory('Hogar', CategoryKind::Expense)])))
        ->toThrow(FinanceException::class, 'no corresponde a una plantilla de tipo Ingreso');

    // An expense may be charged to a card.
    expect($this->service->create(templateData(['account' => $card]))->account_id)->toBe($card->id);
});

// --- Edit ---

it('rejects changing the locked fields', function (array $overrides) {
    $template = $this->service->create(templateData());

    expect(fn () => $this->service->update($template, templateData($overrides)))
        ->toThrow(FinanceException::class, 'El tipo, la frecuencia y el primer mes no se pueden cambiar');
})->with([
    'kind' => [['kind' => 'income']],
    'recurrence' => [['recurrence' => 'yearly']],
    'first month' => [['startsOn' => '2027-01-01']],
]);

it('edits name, duration, amount, days, account, category and nature', function () {
    $template = $this->service->create(templateData());
    $category = makeCategory('Servicios', CategoryKind::Expense);

    $updated = $this->service->update($template, templateData([
        'name' => 'Agua potable', 'dayFrom' => 20, 'dayTo' => 20, 'durationValue' => 6, 'durationUnit' => 'months',
        'amountMode' => 'range', 'amountMin' => money('40'), 'amountMax' => money('50'),
        'account' => $this->bank, 'category' => $category, 'nature' => 'want',
    ]));

    expect($updated->name)->toBe('Agua potable')
        ->and($updated->day_to)->toBe(20)
        ->and($updated->duration_value)->toBe(6)
        ->and($updated->amount_max_cents)->toBe(5000)
        ->and($updated->category_id)->toBe($category->id)
        ->and($updated->nature)->toBe(Nature::Want);
});

it('freezes past occurrences before an edit so it only applies forward', function () {
    freezeGuayaquil('2026-10-02 10:00');
    $template = $this->service->create(templateData(['startsOn' => '2026-10-01']));
    $this->service->skip($template, '2026-10-01', 'De viaje');

    freezeGuayaquil('2026-12-02 10:00');
    $this->service->update($template, templateData(['startsOn' => '2026-10-01', 'dayFrom' => 20, 'dayTo' => 20, 'amountMin' => money('60')]));

    $occurrences = $this->service->occurrencesUntil($template->refresh(), today()->setDate(2027, 1, 1));
    $byPeriod = collect($occurrences)->keyBy(fn ($o) => $o->period->toDateString());

    // October already had a row (skipped): untouched. November is frozen.
    expect($byPeriod['2026-10-01']->status)->toBe(OccurrenceStatus::Skipped)
        ->and($byPeriod['2026-10-01']->row->due_on_override)->toBeNull()
        ->and($byPeriod['2026-11-01']->dueOn->toDateString())->toBe('2026-11-15')
        ->and($byPeriod['2026-11-01']->amountMinCents)->toBe(4500)
        ->and($byPeriod['2026-11-01']->status)->toBe(OccurrenceStatus::Overdue)
        // The current month and the next ones follow the new values.
        ->and($byPeriod['2026-12-01']->dueOn->toDateString())->toBe('2026-12-20')
        ->and($byPeriod['2026-12-01']->amountMinCents)->toBe(6000)
        ->and($byPeriod['2027-01-01']->amountMinCents)->toBe(6000)
        ->and(PaymentOccurrence::count())->toBe(2);
});

it('does not edit an archived template', function () {
    $template = $this->service->archive($this->service->create(templateData()));

    expect(fn () => $this->service->update($template, templateData(['name' => 'Otro'])))
        ->toThrow(FinanceException::class, 'está archivada y no se puede modificar');
});

// --- Archive and delete ---

it('archives a template: the series stops and the history stays', function () {
    $template = $this->service->create(templateData());
    $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '45'));

    $this->service->archive($template);

    expect($template->refresh()->isArchived())->toBeTrue()
        ->and($this->service->pending())->toBe([])
        ->and($this->service->history())->toHaveCount(1);
});

it('deletes a template without history, along with its adjustment rows', function () {
    $template = $this->service->create(templateData());
    $this->service->adjust($template, '2026-12-01', '2026-12-18', money('50'));

    $this->service->delete($template);

    expect(PaymentTemplate::count())->toBe(0)
        ->and(PaymentOccurrence::count())->toBe(0);
});

it('refuses to delete a template with payments or skips and suggests archiving', function (string $action) {
    $template = $this->service->create(templateData());

    $action === 'pay'
        ? $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '45'))
        : $this->service->skip($template, '2026-12-01');

    expect(fn () => $this->service->delete($template))
        ->toThrow(FinanceException::class, 'archívala en lugar de borrarla');

    expect(PaymentTemplate::count())->toBe(1);
})->with(['pay', 'skip']);

// --- Skip, unskip, adjust ---

it('skips and reactivates an occurrence with an optional note', function () {
    $template = $this->service->create(templateData());

    $row = $this->service->skip($template, '2026-12-01', '  Sin servicio  ');

    expect($row->note)->toBe('Sin servicio')
        ->and($this->service->occurrence($template, '2026-12-01')->status)->toBe(OccurrenceStatus::Skipped)
        ->and(fn () => $this->service->skip($template, '2026-12-01'))->toThrow(FinanceException::class, 'Esa ocurrencia ya está omitida.');

    $this->service->unskip($template, '2026-12-01');

    expect($this->service->occurrence($template, '2026-12-01')->status)->toBe(OccurrenceStatus::Pending)
        ->and(fn () => $this->service->unskip($template, '2026-12-01'))->toThrow(FinanceException::class, 'Esa ocurrencia no está omitida.');
});

it('adjusts the due date, amounts and note of an unpaid occurrence', function () {
    $template = $this->service->create(templateData(['amountMode' => 'range', 'amountMin' => money('40'), 'amountMax' => money('50')]));

    $this->service->adjust($template, '2026-12-01', '2026-12-22', money('55'), money('65'), 'Tarifa nueva');
    $occurrence = $this->service->occurrence($template, '2026-12-01');

    expect($occurrence->dueOn->toDateString())->toBe('2026-12-22')
        ->and([$occurrence->amountMinCents, $occurrence->amountMaxCents])->toBe([5500, 6500])
        ->and($occurrence->row->note)->toBe('Tarifa nueva')
        ->and(fn () => $this->service->adjust($template, '2026-12-01', '2026-12-22', money('55')))
        ->toThrow(FinanceException::class, 'El monto máximo debe ser mayor que el mínimo.');
});

it('adjusts a fixed occurrence without a maximum', function () {
    $template = $this->service->create(templateData());

    expect(fn () => $this->service->adjust($template, '2026-12-01', '2026-12-15', money('40'), money('50')))
        ->toThrow(FinanceException::class, 'Un monto fijo no lleva máximo.');

    $this->service->adjust($template, '2026-12-01', '2026-12-15', money('40'));

    expect($this->service->occurrence($template, '2026-12-01')->amountMaxCents)->toBeNull();
});

it('neither skips nor adjusts a paid occurrence', function () {
    $template = $this->service->create(templateData());
    $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '45'));

    expect(fn () => $this->service->skip($template, '2026-12-01'))
        ->toThrow(FinanceException::class, 'Esa ocurrencia ya está pagada y no se puede omitir.')
        ->and(fn () => $this->service->adjust($template, '2026-12-01', '2026-12-20', money('45')))
        ->toThrow(FinanceException::class, 'Esa ocurrencia ya está pagada y no se puede ajustar.');
});

// --- Pay ---

it('pays an expense and links the movement', function () {
    $category = makeCategory('Servicios', CategoryKind::Expense);
    $template = $this->service->create(templateData(['amountMode' => 'range', 'amountMin' => money('40'), 'amountMax' => money('50')]));

    $result = $this->service->pay($template, '2026-12-01', new PaymentInput(money('45'), '2026-12-02', account: $this->bank, category: $category, nature: Nature::Necessary, note: 'Diciembre'));

    expect($result->transaction->amount_cents)->toBe(4500)
        ->and($result->transaction->category_id)->toBe($category->id)
        ->and($result->row->transaction_id)->toBe($result->transaction->id)
        ->and($result->verdict->outcome)->toBe(Verdict::WITHIN)
        ->and($result->verdict->message)->toBe('Pagaste 45.00: dentro del rango (40.00–50.00).')
        ->and($this->service->occurrence($template, '2026-12-01')->status)->toBe(OccurrenceStatus::Paid)
        ->and(balanceOf($this->bank))->toBe(95500);
});

it('pays an income', function () {
    $template = $this->service->create(templateData(['name' => 'Quincena', 'kind' => 'income', 'dayFrom' => 1, 'dayTo' => 3, 'amountMin' => money('500')]));

    $result = $this->service->pay($template, '2026-12-01', new PaymentInput(money('480'), '2026-12-02', account: $this->bank));

    expect($result->transaction->type->value)->toBe('income')
        ->and($result->verdict->outcome)->toBe(Verdict::BELOW)
        ->and($result->verdict->message)->toBe('Recibiste 480.00: 20.00 por debajo del monto esperado (500.00).')
        ->and(balanceOf($this->bank))->toBe(148000);
});

it('pays a contribution with a transfer and links its outgoing row', function () {
    $template = $this->service->create(templateData(['name' => 'Aporte', 'kind' => 'contribution', 'dayFrom' => 20, 'dayTo' => 20, 'account' => $this->fund, 'amountMin' => money('100')]));

    $result = $this->service->pay($template, '2026-12-01', new PaymentInput(money('150'), '2026-12-02', from: $this->bank, to: $this->fund));

    expect($result->transaction->type->value)->toBe('transfer_out')
        ->and($result->transaction->account_id)->toBe($this->bank->id)
        ->and($result->row->transaction_id)->toBe($result->transaction->id)
        ->and($result->verdict->message)->toBe('Aportaste 150.00: 50.00 por encima del monto esperado (100.00).')
        ->and(balanceOf($this->fund))->toBe(15000);

    $other = $this->service->create(templateData(['name' => 'Aporte 2', 'kind' => 'contribution', 'dayFrom' => 20, 'dayTo' => 20, 'account' => $this->fund]));

    expect(fn () => $this->service->pay($other, '2026-12-01', new PaymentInput(money('10'), '2026-12-02', from: $this->fund, to: $this->bank)))
        ->toThrow(FinanceException::class, 'no es de tipo Inversión');
});

it('reports the verdict of a fixed amount', function (string $paid, string $outcome, string $message) {
    $template = $this->service->create(templateData());

    $result = $this->service->pay($template, '2026-12-01', expenseInput($this->bank, $paid));

    expect($result->verdict->outcome)->toBe($outcome)
        ->and($result->verdict->message)->toBe($message);
})->with([
    ['45', Verdict::EQUAL, 'Pagaste 45.00: igual al monto esperado.'],
    ['47.5', Verdict::ABOVE, 'Pagaste 47.50: 2.50 por encima del monto esperado (45.00).'],
    ['40', Verdict::BELOW, 'Pagaste 40.00: 5.00 por debajo del monto esperado (45.00).'],
]);

it('reports the verdict of a range', function (string $paid, string $outcome, string $message) {
    $template = $this->service->create(templateData(['amountMode' => 'range', 'amountMin' => money('40'), 'amountMax' => money('50')]));

    $result = $this->service->pay($template, '2026-12-01', expenseInput($this->bank, $paid));

    expect($result->verdict->outcome)->toBe($outcome)
        ->and($result->verdict->message)->toBe($message);
})->with([
    ['50', Verdict::WITHIN, 'Pagaste 50.00: dentro del rango (40.00–50.00).'],
    ['55', Verdict::ABOVE, 'Pagaste 55.00: 5.00 por encima del máximo (50.00).'],
    ['35', Verdict::BELOW, 'Pagaste 35.00: 5.00 por debajo del mínimo (40.00).'],
]);

it('rejects paying twice, a skipped occurrence and a period outside the series', function () {
    $template = $this->service->create(templateData());
    $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '45'));
    $this->service->skip($template, '2027-01-01');

    expect(fn () => $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '45')))
        ->toThrow(FinanceException::class, 'Esa ocurrencia ya está pagada.')
        ->and(fn () => $this->service->pay($template, '2027-01-01', expenseInput($this->bank, '45')))
        ->toThrow(FinanceException::class, 'Esa ocurrencia está omitida: reactívala para registrar el pago.')
        ->and(fn () => $this->service->pay($template, '2026-11-01', expenseInput($this->bank, '45')))
        ->toThrow(FinanceException::class, 'La plantilla «Agua» no tiene una ocurrencia en ese mes.');

    expect(Transaction::count())->toBe(1);
});

it('rejects paying an occurrence of an archived template', function () {
    $template = $this->service->archive($this->service->create(templateData()));

    expect(fn () => $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '45')))
        ->toThrow(FinanceException::class, 'no tiene una ocurrencia en ese mes');
});

it('saves nothing when the movement is rejected for insufficient balance', function () {
    $cash = makeAccount('Efectivo', AccountType::Cash, '10');
    $template = $this->service->create(templateData());

    expect(fn () => $this->service->pay($template, '2026-12-01', expenseInput($cash, '45')))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Efectivo»');

    expect(Transaction::count())->toBe(0)
        ->and(PaymentOccurrence::count())->toBe(0)
        ->and($this->service->occurrence($template, '2026-12-01')->status)->toBe(OccurrenceStatus::Pending);
});

it('reopens an occurrence when its movement is deleted and lets it be paid again', function () {
    $template = $this->service->create(templateData());
    $first = $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '45'));

    app(TransactionService::class)->delete($first->transaction);

    expect($this->service->occurrence($template, '2026-12-01')->status)->toBe(OccurrenceStatus::Pending)
        ->and($this->service->pending())->toHaveCount(1);

    $second = $this->service->pay($template, '2026-12-01', expenseInput($this->bank, '46'));

    expect($second->row->id)->toBe($first->row->id)
        ->and($second->row->transaction_id)->toBe($second->transaction->id)
        ->and($this->service->occurrence($template, '2026-12-01')->status)->toBe(OccurrenceStatus::Paid);
});

// --- Lists ---

it('lists pending occurrences of active templates only, excluding paid and skipped', function () {
    $water = $this->service->create(templateData());
    $this->service->create(templateData(['name' => 'Luz', 'dayFrom' => 10, 'dayTo' => 10]));
    $this->service->archive($this->service->create(templateData(['name' => 'Archivada'])));
    $paid = $this->service->create(templateData(['name' => 'Pagada', 'dayFrom' => 5, 'dayTo' => 5]));
    $this->service->pay($paid, '2026-12-01', expenseInput($this->bank, '45'));
    $skipped = $this->service->create(templateData(['name' => 'Omitida', 'dayFrom' => 6, 'dayTo' => 6]));
    $this->service->skip($skipped, '2026-12-01');

    expect(array_map(fn ($o) => $o->template->name, $this->service->pending()))->toBe(['Luz', 'Agua'])
        ->and($water->exists)->toBeTrue();
});

it('builds the history of the last 3 months with the verdict against the current amount', function () {
    freezeGuayaquil('2026-09-02 10:00');
    $template = $this->service->create(templateData(['startsOn' => '2026-09-01']));
    $this->service->pay($template, '2026-09-01', expenseInput($this->bank, '45', '2026-09-02'));

    freezeGuayaquil('2026-10-02 10:00');
    $october = $this->service->pay($template, '2026-10-01', expenseInput($this->bank, '45', '2026-10-02'));

    freezeGuayaquil('2026-12-02 10:00');
    $this->service->skip($template, '2026-11-01', 'Viaje');
    app(TransactionService::class)->update($october->transaction, $this->bank, null, money('50'), '2026-10-02', Nature::Necessary);

    $history = $this->service->history();

    // September falls outside October–December.
    expect(array_map(fn ($o) => [$o->period->toDateString(), $o->status], $history))->toBe([
        ['2026-11-01', OccurrenceStatus::Skipped],
        ['2026-10-01', OccurrenceStatus::Paid],
    ])
        ->and($this->service->verdict($history[1])->message)->toBe('Pagaste 50.00: 5.00 por encima del monto esperado (45.00).')
        ->and($this->service->verdict($history[0]))->toBeNull();
});

// --- Alert days ---

it('stores the alert days of an expense or a contribution, 3 by default', function () {
    expect($this->service->create(templateData())->alert_days_before)->toBe(3)
        ->and($this->service->create(templateData(['name' => 'Cero', 'alertDaysBefore' => 0]))->alert_days_before)->toBe(0)
        ->and($this->service->create(templateData(['name' => 'Treinta', 'alertDaysBefore' => 30]))->alert_days_before)->toBe(30)
        ->and($this->service->create(templateData(['name' => 'Aporte', 'kind' => 'contribution', 'account' => $this->fund, 'alertDaysBefore' => 7]))->alert_days_before)->toBe(7);
});

it('rejects alert days out of range', function (int $days) {
    expect(fn () => $this->service->create(templateData(['alertDaysBefore' => $days])))
        ->toThrow(FinanceException::class, 'Los días de aviso deben estar entre 0 y 30.');
})->with([-1, 31]);

it('ignores the alert days of an income', function () {
    $income = $this->service->create(templateData(['kind' => 'income', 'alertDaysBefore' => 99]));

    expect($income->alert_days_before)->toBe(3);
});

it('edits the alert days after creating the template', function () {
    $template = $this->service->create(templateData());

    expect($this->service->update($template, templateData(['alertDaysBefore' => 10]))->alert_days_before)->toBe(10);
});
