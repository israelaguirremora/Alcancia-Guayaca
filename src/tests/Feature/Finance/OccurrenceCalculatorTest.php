<?php

use App\Finance\OccurrenceCalculator;
use App\Finance\OccurrenceStatus;
use App\Finance\PaymentKind;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use Carbon\CarbonImmutable;

/**
 * Unsaved template: the calculator never queries the database.
 *
 * @param  array<string, mixed>  $attributes
 */
function calcTemplate(array $attributes = []): PaymentTemplate
{
    $template = new PaymentTemplate([
        'name' => 'Plantilla',
        'kind' => 'expense',
        'recurrence' => 'monthly',
        'starts_on' => '2026-12-01',
        'day_from' => 15,
        'day_to' => 15,
        'duration_value' => null,
        'duration_unit' => null,
        'amount_mode' => 'fixed',
        'amount_min_cents' => 4500,
        'amount_max_cents' => null,
        ...$attributes,
    ]);
    $template->id = $attributes['id'] ?? 1;

    return $template;
}

function calcDate(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'America/Guayaquil');
}

/**
 * @param  list<\App\Finance\Occurrence>  $occurrences
 * @return list<string>
 */
function dueDates(array $occurrences): array
{
    return array_map(fn ($occurrence) => $occurrence->dueOn->toDateString(), $occurrences);
}

beforeEach(function () {
    $this->calc = new OccurrenceCalculator;
    $this->today = calcDate('2026-12-02');
});

it('clamps day 31 to the last day of February and of 30-day months', function () {
    $template = calcTemplate(['starts_on' => '2027-01-01', 'day_from' => 31, 'day_to' => 31]);

    expect(dueDates($this->calc->until($template, [], calcDate('2027-04-01'), $this->today)))
        ->toBe(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30']);
});

it('uses February 29 in a leap year', function () {
    $template = calcTemplate(['starts_on' => '2028-02-01', 'day_from' => 31, 'day_to' => 31, 'recurrence' => 'once']);

    expect(dueDates($this->calc->until($template, [], calcDate('2028-12-01'), $this->today)))->toBe(['2028-02-29']);
});

it('repeats a monthly template every month from its first month', function () {
    expect(dueDates($this->calc->until(calcTemplate(), [], calcDate('2027-03-01'), $this->today)))
        ->toBe(['2026-12-15', '2027-01-15', '2027-02-15', '2027-03-15']);
});

it('repeats a yearly template in the month of its first month', function () {
    $template = calcTemplate(['recurrence' => 'yearly', 'starts_on' => '2027-03-01']);

    expect(dueDates($this->calc->until($template, [], calcDate('2029-12-01'), $this->today)))
        ->toBe(['2027-03-15', '2028-03-15', '2029-03-15']);
});

it('yields a single occurrence for a one-time template', function () {
    $template = calcTemplate(['recurrence' => 'once', 'starts_on' => '2027-02-01']);

    expect(dueDates($this->calc->until($template, [], calcDate('2030-01-01'), $this->today)))->toBe(['2027-02-15'])
        ->and($this->calc->find($template, [], '2027-03-01', $this->today))->toBeNull();
});

it('has no end when permanent', function () {
    expect($this->calc->until(calcTemplate(), [], calcDate('2029-12-01'), $this->today))->toHaveCount(37);
});

it('yields 4 installments for 4 months from December 1', function () {
    $template = calcTemplate(['duration_value' => 4, 'duration_unit' => 'months', 'day_from' => 31, 'day_to' => 31]);

    expect(dueDates($this->calc->until($template, [], calcDate('2028-01-01'), $this->today)))
        ->toBe(['2026-12-31', '2027-01-31', '2027-02-28', '2027-03-31']);
});

it('includes only due dates before the start plus 45 days', function () {
    $fifteenth = calcTemplate(['duration_value' => 45, 'duration_unit' => 'days']);
    $tenth = calcTemplate(['duration_value' => 45, 'duration_unit' => 'days', 'day_from' => 10, 'day_to' => 10]);

    // End: 2027-01-15 (exclusive).
    expect(dueDates($this->calc->until($fifteenth, [], calcDate('2027-12-01'), $this->today)))->toBe(['2026-12-15'])
        ->and(dueDates($this->calc->until($tenth, [], calcDate('2027-12-01'), $this->today)))->toBe(['2026-12-10', '2027-01-10']);
});

it('yields 2 occurrences for a yearly template lasting 2 years', function () {
    $template = calcTemplate(['recurrence' => 'yearly', 'duration_value' => 2, 'duration_unit' => 'years']);

    expect(dueDates($this->calc->until($template, [], calcDate('2035-01-01'), $this->today)))->toBe(['2026-12-15', '2027-12-15'])
        ->and($this->calc->find($template, [], '2028-12-01', $this->today))->toBeNull();
});

it('yields nothing for an archived template', function () {
    $template = calcTemplate(['archived_at' => now()]);

    expect($this->calc->until($template, [], calcDate('2027-12-01'), $this->today))->toBe([])
        ->and($this->calc->find($template, [], '2026-12-01', $this->today))->toBeNull();
});

it('keeps due_from on or before the due date', function () {
    $template = calcTemplate(['kind' => 'income', 'starts_on' => '2027-02-01', 'day_from' => 29, 'day_to' => 31]);
    $occurrence = $this->calc->find($template, [], '2027-02-01', $this->today);

    expect($occurrence->dueFrom->toDateString())->toBe('2027-02-28')
        ->and($occurrence->dueOn->toDateString())->toBe('2027-02-28');

    $moved = new PaymentOccurrence(['period' => '2027-02-01', 'due_on_override' => '2027-02-10']);
    $occurrence = $this->calc->find($template, ['2027-02-01' => $moved], '2027-02-01', $this->today);

    expect($occurrence->dueFrom->toDateString())->toBe('2027-02-10')
        ->and($occurrence->dueOn->toDateString())->toBe('2027-02-10');
});

it('stops after the maximum number of periods', function () {
    $template = calcTemplate(['starts_on' => '2026-01-01']);

    expect($this->calc->until($template, [], calcDate('2300-01-01'), $this->today))->toHaveCount(OccurrenceCalculator::MAX_PERIODS);
});

it('rejects periods outside the series', function () {
    $template = calcTemplate(['recurrence' => 'yearly']);

    expect($this->calc->find($template, [], '2026-11-01', $this->today))->toBeNull()
        ->and($this->calc->find($template, [], '2027-01-01', $this->today))->toBeNull()
        ->and($this->calc->find($template, [], '2027-12-01', $this->today))->not->toBeNull();
});

it('computes pending and overdue from the due date and today', function () {
    $template = calcTemplate(['starts_on' => '2026-11-01', 'day_from' => 2, 'day_to' => 2]);
    [$november, $december] = $this->calc->until($template, [], calcDate('2026-12-01'), $this->today);

    // Due today is still pending.
    expect($november->status)->toBe(OccurrenceStatus::Overdue)
        ->and($december->status)->toBe(OccurrenceStatus::Pending)
        ->and($november->status->label(PaymentKind::Expense))->toBe('Vencido')
        ->and($december->status->label(PaymentKind::Expense))->toBe('Por pagar');
});

it('labels an overdue income as unconfirmed', function () {
    $template = calcTemplate(['kind' => 'income', 'starts_on' => '2026-11-01', 'day_from' => 14, 'day_to' => 17]);
    [$november] = $this->calc->until($template, [], calcDate('2026-11-01'), $this->today);

    expect($november->status)->toBe(OccurrenceStatus::Overdue)
        ->and($november->status->label(PaymentKind::Income))->toBe('Sin confirmar')
        ->and(OccurrenceStatus::Pending->label(PaymentKind::Income))->toBe('Esperado');
});

it('derives paid and skipped from the stored row, and reopens a deleted payment', function () {
    $template = calcTemplate(['starts_on' => '2026-11-01']);
    $transaction = new Transaction(['amount_cents' => 4500]);
    $paid = new PaymentOccurrence(['period' => '2026-11-01', 'transaction_id' => 10]);
    $paid->setRelation('transaction', $transaction);
    $skipped = new PaymentOccurrence(['period' => '2026-12-01', 'skipped_at' => now()]);

    $occurrences = $this->calc->until($template, ['2026-11-01' => $paid, '2026-12-01' => $skipped], calcDate('2026-12-01'), $this->today);

    expect($occurrences[0]->status)->toBe(OccurrenceStatus::Paid)
        ->and($occurrences[0]->transaction())->toBe($transaction)
        ->and($occurrences[1]->status)->toBe(OccurrenceStatus::Skipped);

    $transaction->deleted_at = now();
    $reopened = $this->calc->find($template, ['2026-11-01' => $paid], '2026-11-01', $this->today);

    expect($reopened->status)->toBe(OccurrenceStatus::Overdue)
        ->and($reopened->transaction())->toBeNull();
});

it('uses the amounts of the occurrence when overridden', function () {
    $template = calcTemplate(['amount_mode' => 'range', 'amount_min_cents' => 4000, 'amount_max_cents' => 5000]);
    $row = new PaymentOccurrence(['period' => '2026-12-01', 'amount_min_cents_override' => 6000, 'amount_max_cents_override' => 7000]);

    $plain = $this->calc->find($template, [], '2026-12-01', $this->today);
    $adjusted = $this->calc->find($template, ['2026-12-01' => $row], '2026-12-01', $this->today);

    expect([$plain->amountMinCents, $plain->amountMaxCents])->toBe([4000, 5000])
        ->and([$adjusted->amountMinCents, $adjusted->amountMaxCents])->toBe([6000, 7000]);
});

it('lists every overdue occurrence and the pending ones starting within 30 days, by due date', function () {
    $old = calcTemplate(['id' => 1, 'name' => 'Vieja', 'starts_on' => '2026-09-01', 'day_from' => 20, 'day_to' => 20]);
    $income = calcTemplate(['id' => 2, 'name' => 'Sueldo', 'kind' => 'income', 'starts_on' => '2026-12-01', 'day_from' => 29, 'day_to' => 31]);
    $far = calcTemplate(['id' => 3, 'name' => 'Lejana', 'starts_on' => '2027-01-01', 'day_from' => 5, 'day_to' => 5]);

    // today 2026-12-02; horizon 2027-01-01.
    $horizon = $this->calc->horizon($this->today);
    $all = [
        ...$this->calc->until($old, [], $horizon, $this->today),
        ...$this->calc->until($income, [], $horizon, $this->today),
        ...$this->calc->until($far, [], $horizon, $this->today),
    ];

    $list = $this->calc->pendingList($all, $this->today);

    // Old: Sep, Oct, Nov overdue; Dec 20 pending. Income Dec 29–31 pending.
    // Lejana Jan 5 starts after the horizon.
    expect(array_map(fn ($o) => $o->template->name.' '.$o->dueOn->toDateString(), $list))->toBe([
        'Vieja 2026-09-20',
        'Vieja 2026-10-20',
        'Vieja 2026-11-20',
        'Vieja 2026-12-20',
        'Sueldo 2026-12-31',
    ]);
});

it('includes a pending occurrence whose due_from is exactly 30 days away', function () {
    $template = calcTemplate(['starts_on' => '2027-01-01', 'day_from' => 1, 'day_to' => 1]);
    $today = calcDate('2026-12-02');

    $list = $this->calc->pendingList($this->calc->until($template, [], $this->calc->horizon($today), $today), $today);

    expect(dueDates($list))->toBe(['2027-01-01'])
        ->and($this->calc->pendingList($this->calc->until($template, [], $this->calc->horizon(calcDate('2026-12-01')), calcDate('2026-12-01')), calcDate('2026-12-01')))->toBe([]);
});
