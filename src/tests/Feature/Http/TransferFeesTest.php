<?php

use App\Finance\AccountType;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Transfer fees through the forms, the pages and the dashboard.
*/

/**
 * @param  array<string, mixed>  $overrides
 */
function feeTemplate(array $overrides = []): PaymentTemplate
{
    return app(ScheduledPaymentService::class)->create(new TemplateData(...[
        'name' => 'Fideicomiso',
        'kind' => 'expense',
        'recurrence' => 'monthly',
        'startsOn' => '2026-12-01',
        'dayFrom' => 15,
        'dayTo' => 15,
        'durationValue' => null,
        'durationUnit' => null,
        'amountMode' => 'range',
        'amountMin' => Money::parse('90'),
        'amountMax' => Money::parse('110'),
        'feeAmount' => Money::parse('0.25'),
        ...$overrides,
    ]));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function transferPayload(array $overrides = []): array
{
    return [
        'type' => 'transfer',
        'amount' => '100',
        'from_account_id' => test()->main->id,
        'to_account_id' => test()->trust->id,
        'occurred_on' => '2026-12-05',
        'note' => '',
        'fee' => '0,25',
        ...$overrides,
    ];
}

function feeRow(): Transaction
{
    return Transaction::query()->whereNotNull('fee_of_id')->sole();
}

beforeEach(function () {
    freezeGuayaquil('2026-12-05 10:00');
    $this->actingAs(User::factory()->create());
    $this->movements = app(TransactionService::class);
    $this->main = makeAccount('Cuenta principal', AccountType::Savings, '1000');
    $this->trust = makeAccount('Fideicomiso', AccountType::Investment, '0');
});

// --- Movement form ---

it('records a transfer with a fee from the movement form', function () {
    $this->post(route('movements.store'), transferPayload())->assertSessionHasNoErrors();

    expect(feeRow()->amount_cents)->toBe(25)
        ->and(balanceOf($this->main))->toBe(89975)
        ->and(balanceOf($this->trust))->toBe(10000);
});

it('validates the fee like any other money field', function (string $fee, string $message) {
    $this->post(route('movements.store'), transferPayload(['fee' => $fee]))
        ->assertSessionHasErrors(['fee' => $message]);

    expect(Transaction::count())->toBe(0);
})->with([
    'letters' => ['abc', 'Monto inválido: "abc". Usa solo números, con punto o coma para hasta 2 decimales y sin separador de miles (por ejemplo 1234.56).'],
    'three decimals' => ['0.255', 'Monto inválido: "0.255". Usa solo números, con punto o coma para hasta 2 decimales y sin separador de miles (por ejemplo 1234.56).'],
    'negative' => ['-1', 'Monto inválido: "-1". Usa solo números, con punto o coma para hasta 2 decimales y sin separador de miles (por ejemplo 1234.56).'],
]);

it('rejects a fee on a plain expense or an income', function (string $type) {
    $this->post(route('movements.store'), [
        'type' => $type, 'amount' => '10', 'account_id' => $this->main->id,
        'nature' => $type === 'expense' ? 'necessary' : null,
        'occurred_on' => '2026-12-05', 'fee' => '0.25',
    ])->assertSessionHasErrors(['fee' => TransactionService::FEE_NOT_ALLOWED]);

    expect(Transaction::count())->toBe(0);
})->with(['expense', 'income']);

it('edits and removes the fee of a transfer from its form', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));

    $this->put(route('movements.update', $transfer->out), transferPayload(['fee' => '0.40']))->assertSessionHasNoErrors();
    expect(feeRow()->amount_cents)->toBe(40);

    $this->put(route('movements.update', $transfer->out), transferPayload(['fee' => '']))->assertSessionHasNoErrors();
    expect(Transaction::query()->whereNotNull('fee_of_id')->exists())->toBeFalse()
        ->and(balanceOf($this->main))->toBe(90000);
});

it('takes a fee when editing an expense that paid an occurrence, not a plain one', function () {
    $template = feeTemplate();
    $paid = app(ScheduledPaymentService::class)->pay($template, '2026-12-01', new App\Finance\PaymentInput(money('100'), '2026-12-05', account: $this->main, nature: Nature::Necessary))->transaction;
    $plain = $this->movements->recordExpense($this->main, null, money('10'), '2026-12-05', Nature::Want);
    $payload = ['amount' => '100', 'account_id' => $this->main->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-05', 'fee' => '0.30'];

    $this->put(route('movements.update', $paid), $payload)->assertSessionHasNoErrors();
    expect(feeRow()->fee_of_id)->toBe($paid->id)
        ->and(feeRow()->amount_cents)->toBe(30);

    $this->put(route('movements.update', $plain), [...$payload, 'amount' => '10'])
        ->assertSessionHasErrors(['fee' => TransactionService::FEE_NOT_ALLOWED]);
});

it('refuses to edit or delete a fee row through the movement routes', function () {
    $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));
    $fee = feeRow();

    $this->put(route('movements.update', $fee), ['amount' => '1', 'account_id' => $this->main->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-05'])
        ->assertSessionHasErrors(['form' => TransactionService::FEE_LOCKED]);
    $this->delete(route('movements.destroy', $fee))
        ->assertSessionHasErrors(['form' => TransactionService::FEE_LOCKED]);

    expect($fee->fresh()->amount_cents)->toBe(25)
        ->and($fee->fresh()->trashed())->toBeFalse();
});

it('deletes the fee with its parent through the movement routes', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));

    $this->delete(route('movements.destroy', $transfer->out))->assertSessionHasNoErrors();

    expect(Transaction::count())->toBe(0)
        ->and(balanceOf($this->main))->toBe(100000);
});

// --- Refunds ---

it('never offers or accepts a fee row as a refundable expense', function () {
    $expense = $this->movements->recordExpense($this->main, null, money('40'), '2026-12-05', Nature::Necessary, null, money('0.25'));
    $fee = feeRow();

    $ids = collect($this->getJson(route('refunds.candidates'))->json('expenses'))->pluck('id')->all();

    expect($ids)->toBe([$expense->id]);

    $this->post(route('refunds.store'), [
        'refund_of_id' => $fee->id, 'account_id' => $this->main->id, 'amount' => '0.25', 'occurred_on' => '2026-12-05',
    ])->assertSessionHasErrors(['refund_of_id' => TransactionService::FEE_NOT_REFUNDABLE]);
});

// --- Movimientos page ---

it('lists the fee as its own locked row linked to its parent', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));
    $fee = feeRow();

    $this->get(route('movements.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('movements', 2)
            ->where('movements.0.id', $fee->id)
            ->where('movements.0.kind', 'expense')
            ->where('movements.0.amount_display', '-0.25')
            ->where('movements.0.category_label', 'Comisiones bancarias')
            ->where('movements.0.nature_label', 'Necesario')
            ->where('movements.0.is_fee', true)
            ->where('movements.0.fee_of', ['id' => $transfer->out->id, 'label' => 'Comisión de la transferencia de 100.00 del 5 dic 2026'])
            ->where('movements.0.fee_editable', false)
            ->where('movements.0.refund', null)
            ->where('movements.1.id', $transfer->out->id)
            ->where('movements.1.is_fee', false)
            ->where('movements.1.fee_label', 'Comisión: 0.25')
            ->where('movements.1.fee_editable', true)
            ->where('movements.1.edit.fee', '0.25'));
});

it('marks a plain expense as not taking a fee', function () {
    $this->movements->recordExpense($this->main, null, money('10'), '2026-12-05', Nature::Want);

    $this->get(route('movements.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('movements.0.fee_editable', false)
            ->where('movements.0.fee_label', null)
            ->where('movements.0.edit.fee', ''));
});

// --- Dashboard ---

it('counts fee rows in the dashboard expenses without touching its aggregation', function () {
    $this->movements->recordExpense($this->main, null, money('10'), '2026-12-02', Nature::Necessary);
    $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('months.2.key', '2026-12')
            ->where('expenses.series.0.key', 'necessary')
            ->where('expenses.series.0.values.2.formatted', '10.25')
            ->where('expenses.totals.2.formatted', '10.25'));
});

// --- Scheduled payments ---

it('stores the default fee of a template from its form and shows it back', function () {
    $this->post(route('scheduled.templates.store'), [
        'name' => 'Seguro', 'kind' => 'expense', 'recurrence' => 'monthly', 'starts_month' => '2026-12',
        'duration_mode' => 'permanent', 'amount_mode' => 'fixed', 'amount_min' => '45',
        'day_from' => '15', 'day_to' => '15', 'account_id' => null, 'category_id' => null,
        'nature' => 'necessary', 'alert_days_before' => '3', 'fee_amount' => '0.25',
    ])->assertSessionHasNoErrors();

    expect(PaymentTemplate::sole()->fee_amount_cents)->toBe(25);

    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('templates.active.0.values.fee_amount', '0.25'));
});

it('ignores a default fee sent for an income template', function () {
    $this->post(route('scheduled.templates.store'), [
        'name' => 'Sueldo', 'kind' => 'income', 'recurrence' => 'monthly', 'starts_month' => '2026-12',
        'duration_mode' => 'permanent', 'amount_mode' => 'fixed', 'amount_min' => '1000',
        'day_from' => '1', 'day_to' => '5', 'account_id' => null, 'category_id' => null, 'fee_amount' => '0.25',
    ])->assertSessionHasNoErrors();

    expect(PaymentTemplate::sole()->fee_amount_cents)->toBeNull();
});

it('pre-fills the payment with the template fee', function () {
    feeTemplate();

    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.0.pay.values.fee', '0.25'));
});

it('pays an occurrence with a fee kept apart from the verdict', function () {
    $template = feeTemplate();

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '110', 'account_id' => $this->main->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-05', 'fee' => '0.25',
    ])->assertSessionHasNoErrors()
        // 110.00 is the maximum: the fee does not push it out of range.
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pago registrado. Pagaste 110.00: dentro del rango (90.00–110.00).']);

    $payment = PaymentOccurrence::sole()->transaction;

    expect($payment->amount_cents)->toBe(11000)
        ->and(feeRow()->fee_of_id)->toBe($payment->id)
        ->and(balanceOf($this->main))->toBe(88975);
});

it('pays a contribution with a fee charged to its source account', function () {
    $template = feeTemplate(['name' => 'Aporte', 'kind' => 'contribution', 'account' => $this->trust, 'amountMode' => 'fixed', 'amountMin' => Money::parse('100'), 'amountMax' => null]);

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '100', 'from_account_id' => $this->main->id, 'to_account_id' => $this->trust->id, 'occurred_on' => '2026-12-05', 'fee' => '0.25',
    ])->assertSessionHasNoErrors();

    expect(feeRow()->account_id)->toBe($this->main->id)
        ->and(balanceOf($this->main))->toBe(89975)
        ->and(balanceOf($this->trust))->toBe(10000);
});

it('pays an occurrence without a fee when the field is left empty', function () {
    $template = feeTemplate();

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '100', 'account_id' => $this->main->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-05', 'fee' => '',
    ])->assertSessionHasNoErrors();

    expect(Transaction::count())->toBe(1);
});

it('rejects a fee when paying an income', function () {
    $template = feeTemplate(['name' => 'Sueldo', 'kind' => 'income', 'dayFrom' => 1, 'dayTo' => 5, 'feeAmount' => null]);

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '100', 'account_id' => $this->main->id, 'occurred_on' => '2026-12-05', 'fee' => '0.25',
    ])->assertSessionHasErrors(['fee' => TransactionService::FEE_NOT_ALLOWED]);

    expect(Transaction::count())->toBe(0);
});

it('creates no fee when skipping, and keeps the fee apart from an adjusted amount', function () {
    $template = feeTemplate();

    $this->post(route('scheduled.occurrences.skip', ['template' => $template, 'period' => '2026-12']), ['note' => ''])
        ->assertSessionHasNoErrors();
    expect(Transaction::count())->toBe(0);

    $this->post(route('scheduled.occurrences.unskip', ['template' => $template, 'period' => '2026-12']))->assertSessionHasNoErrors();
    $this->put(route('scheduled.occurrences.adjust', ['template' => $template, 'period' => '2026-12']), [
        'due_on' => '2026-12-20', 'amount_min' => '120', 'amount_max' => '130', 'note' => '',
    ])->assertSessionHasNoErrors();

    // The pre-filled fee is still the template's; the adjusted range is the payment's alone.
    $this->get(route('scheduled.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending.0.pay.values.fee', '0.25')
            ->where('pending.0.pay.amount_hint', 'Monto esperado: entre 120.00 y 130.00.'));

    $this->post(route('scheduled.occurrences.pay', ['template' => $template, 'period' => '2026-12']), [
        'amount' => '120', 'account_id' => $this->main->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-05', 'fee' => '0.25',
    ])->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pago registrado. Pagaste 120.00: dentro del rango (120.00–130.00).']);

    expect(PaymentOccurrence::sole()->transaction->amount_cents)->toBe(12000)
        ->and(feeRow()->amount_cents)->toBe(25);
});

// --- Isolation ---

it('keeps fee rows of another user out of reach', function () {
    $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));
    $theirFee = feeRow();
    $owner = auth()->user();

    $intruder = User::factory()->create();
    $this->actingAs($intruder);
    $bank = makeAccount('Banco B', AccountType::Savings, '100');
    $fund = makeAccount('Fondo B', AccountType::Investment, '0');
    $this->movements->recordTransfer($bank, $fund, money('10'), '2026-12-05', null, money('0.50'));

    // Both users have fee rows before comparing.
    expect(Transaction::acrossAllUsers()->where('user_id', $owner->id)->whereNotNull('fee_of_id')->count())->toBe(1)
        ->and(Transaction::query()->whereNotNull('fee_of_id')->count())->toBe(1);

    $this->get(route('movements.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('movements', 2)
            ->where('movements.0.fee_label', null)
            ->where('movements.0.is_fee', true)
            ->where('movements.0.amount_display', '-0.50'));

    $this->put(route('movements.update', $theirFee), ['amount' => '1', 'account_id' => $bank->id, 'nature' => 'necessary', 'occurred_on' => '2026-12-05'])->assertNotFound();
    $this->delete(route('movements.destroy', $theirFee))->assertNotFound();
    $this->post(route('refunds.store'), ['refund_of_id' => $theirFee->id, 'account_id' => $bank->id, 'amount' => '0.25', 'occurred_on' => '2026-12-05'])
        ->assertSessionHasErrors('refund_of_id');

    expect(Transaction::acrossAllUsers()->whereKey($theirFee->id)->value('amount_cents'))->toBe(25);
});
