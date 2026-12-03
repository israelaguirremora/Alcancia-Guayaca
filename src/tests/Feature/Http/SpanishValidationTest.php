<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\Money;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Models\User;
use Illuminate\Support\ViewErrorBag;

/**
 * Every validation message of the last request (all bags).
 *
 * @return list<string>
 */
function validationMessages(): array
{
    $errors = session('errors');

    if ($errors === null) {
        return [];
    }

    $messages = [];

    // A ViewErrorBag, or a plain array of bags / fields (depending on how
    // the session stores them): collect every string message.
    $source = $errors instanceof ViewErrorBag
        ? array_map(fn ($bag) => $bag->all(), $errors->getBags())
        : $errors;

    array_walk_recursive($source, function ($message) use (&$messages) {
        if (is_string($message)) {
            $messages[] = $message;
        }
    });

    return $messages;
}

/**
 * Fails when a message looks English (Laravel's default texts).
 *
 * @param  list<string>  $messages
 */
function expectSpanish(array $messages, int $atLeast): void
{
    expect(count($messages))->toBeGreaterThanOrEqual($atLeast);

    foreach ($messages as $message) {
        expect($message)->not->toMatch('/\b(The|field|must|may not|characters|selected|is invalid|greater than|less than|between|format|does not|match)\b/');
    }
}

beforeEach(function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs(User::factory()->create());
    $this->bank = makeAccount('Banco', AccountType::Savings, '100');
});

it('reports account errors in Spanish', function () {
    $this->post(route('accounts.store'), [
        'name' => str_repeat('a', 101),
        'type' => 'loan',
        'opening_balance' => 'abc',
        'counts_as_available' => 'quizás',
    ]);
    expectSpanish(validationMessages(), 4);
    expect(validationMessages())->toContain('El campo nombre no puede superar 100 caracteres.');

    $this->post(route('accounts.store'), [
        'name' => 'Visa', 'type' => 'credit_card', 'opening_balance' => '1',
        'cutoff_day' => '40', 'payment_due_day' => 'x', 'alert_days_before' => '31',
    ]);
    expectSpanish(validationMessages(), 3);
    expect(validationMessages())->toContain('El campo día de corte debe estar entre 1 y 31.')
        ->toContain('El campo días de aviso debe estar entre 0 y 30.');

    $card = makeCard('Visa');
    $this->put(route('accounts.update', $card), ['name' => '', 'cutoff_day' => '0', 'payment_due_day' => '32', 'alert_days_before' => '-1']);
    expectSpanish(validationMessages(), 4);
});

it('reports category errors in Spanish', function () {
    $this->post(route('categories.store'), ['name' => str_repeat('a', 101), 'kind' => 'other', 'parent_id' => 'x']);
    expectSpanish(validationMessages(), 3);

    $this->post(route('categories.store'), ['name' => 'Hogar', 'kind' => 'expense', 'parent_id' => 999999]);
    expectSpanish(validationMessages(), 1);

    $category = makeCategory('Hogar', CategoryKind::Expense);
    $this->put(route('categories.update', $category), ['name' => str_repeat('a', 101)]);
    expectSpanish(validationMessages(), 1);

    $this->delete(route('categories.destroy', $category), ['resolution' => 'quemar', 'target_id' => 'x']);
    expectSpanish(validationMessages(), 2);
});

it('reports movement errors in Spanish', function () {
    $this->post(route('movements.store'), ['type' => 'gift']);
    expectSpanish(validationMessages(), 2);

    $this->post(route('movements.store'), [
        'type' => 'expense', 'amount' => '1,234.56', 'occurred_on' => '02/12/2026',
        'note' => str_repeat('a', 501), 'account_id' => 'x', 'category_id' => 'x', 'nature' => 'luxury',
    ]);
    expectSpanish(validationMessages(), 6);
    expect(validationMessages())->toContain('El campo nota no puede superar 500 caracteres.');

    $this->post(route('movements.store'), [
        'type' => 'transfer', 'amount' => '0', 'occurred_on' => '2026-12-02',
        'from_account_id' => $this->bank->id, 'to_account_id' => $this->bank->id, 'nature' => 'want',
    ]);
    expectSpanish(validationMessages(), 3);
});

it('reports scheduled payment errors in Spanish', function () {
    $this->post(route('scheduled.templates.store'), [
        'name' => str_repeat('a', 101), 'kind' => 'loan', 'recurrence' => 'weekly', 'starts_month' => '12-2026',
        'duration_mode' => 'limited', 'duration_value' => '1000', 'duration_unit' => 'weeks',
        'amount_mode' => 'free', 'amount_min' => 'abc', 'day_from' => '0', 'day_to' => 'x',
        'category_id' => 'x', 'nature' => 'luxury', 'alert_days_before' => '31',
    ]);
    expectSpanish(validationMessages(), 12);

    $template = app(ScheduledPaymentService::class)->create(new TemplateData(
        name: 'Agua', kind: 'expense', recurrence: 'monthly', startsOn: '2026-12-01', dayFrom: 15, dayTo: 15,
        durationValue: null, durationUnit: null, amountMode: 'fixed', amountMin: Money::parse('45'), amountMax: null,
    ));
    $occurrence = ['template' => $template, 'period' => '2026-12'];

    $this->put(route('scheduled.occurrences.adjust', $occurrence), ['due_on' => '15/12/2026', 'amount_min' => 'x', 'amount_max' => '50', 'note' => str_repeat('a', 501)]);
    expectSpanish(validationMessages(), 4);

    $this->post(route('scheduled.occurrences.skip', $occurrence), ['note' => str_repeat('a', 501)]);
    expectSpanish(validationMessages(), 1);

    $this->post(route('scheduled.occurrences.pay', $occurrence), ['amount' => 'x', 'occurred_on' => 'x', 'account_id' => 'x', 'note' => str_repeat('a', 501)]);
    expectSpanish(validationMessages(), 4);
});
