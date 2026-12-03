<?php

use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Models\Account;
use App\Models\User;

beforeEach(function () {
    freezeGuayaquil('2026-11-29 10:00');
    $this->actingAs(User::factory()->create());
});

it('creates a checking account with a negative opening balance', function () {
    $this->post(route('accounts.store'), [
        'name' => 'Corriente',
        'type' => 'checking',
        'opening_balance' => '-12,5',
        'counts_as_available' => true,
    ])->assertRedirect(route('accounts.index'))->assertSessionHasNoErrors();

    $account = Account::sole();

    expect($account->type)->toBe(AccountType::Checking)
        ->and($account->opening_balance_cents)->toBe(-1250)
        ->and($account->counts_as_available)->toBeTrue();
});

it('rejects a negative opening balance on a cash account as a form error', function () {
    $this->post(route('accounts.store'), [
        'name' => 'Efectivo',
        'type' => 'cash',
        'opening_balance' => '-12,5',
    ])->assertSessionHasErrors(['form' => 'El saldo inicial de una cuenta de Efectivo no puede ser negativo.']);

    expect(Account::count())->toBe(0);
});

it('creates a credit card with its first billing rule', function () {
    $this->post(route('accounts.store'), [
        'name' => 'Visa',
        'type' => 'credit_card',
        'opening_balance' => '350.40',
        'cutoff_day' => '20',
        'payment_due_day' => '10',
        'alert_days_before' => '5',
    ])->assertRedirect(route('accounts.index'))->assertSessionHasNoErrors();

    $card = Account::sole();
    $rule = $card->billingRules()->sole();

    expect($card->opening_balance_cents)->toBe(-35040)
        ->and($card->counts_as_available)->toBeFalse()
        ->and($rule->effective_from->toDateString())->toBe('2026-11-01')
        ->and($rule->payment_due_day)->toBe(10);
});

it('rejects malformed amounts as a field error', function (string $amount) {
    $this->post(route('accounts.store'), [
        'name' => 'Banco',
        'type' => 'savings',
        'opening_balance' => $amount,
    ])->assertSessionHasErrors(['opening_balance' => "Monto inválido: \"{$amount}\". Usa solo números, con punto o coma para hasta 2 decimales y sin separador de miles (por ejemplo 1234.56)."]);

    expect(Account::count())->toBe(0);
})->with(['12.555', '1,234.56']);

it('rejects a negative initial debt on a card', function () {
    $this->post(route('accounts.store'), [
        'name' => 'Visa',
        'type' => 'credit_card',
        'opening_balance' => '-5',
        'cutoff_day' => '20',
        'payment_due_day' => '10',
        'alert_days_before' => '5',
    ])->assertSessionHasErrors('opening_balance');
});

it('rejects card fields on a regular account', function () {
    $this->post(route('accounts.store'), [
        'name' => 'Banco',
        'type' => 'savings',
        'opening_balance' => '10',
        'cutoff_day' => '20',
        'payment_due_day' => '10',
        'alert_days_before' => '5',
    ])->assertSessionHasErrors([
        'cutoff_day' => 'El campo día de corte no aplica a este tipo de cuenta.',
        'payment_due_day',
        'alert_days_before',
    ]);

    expect(Account::count())->toBe(0);
});

it('requires the card billing fields', function () {
    $this->post(route('accounts.store'), [
        'name' => 'Visa',
        'type' => 'credit_card',
        'opening_balance' => '0',
    ])->assertSessionHasErrors([
        'cutoff_day' => 'El campo día de corte es obligatorio.',
        'payment_due_day',
        'alert_days_before',
    ]);
});

it('shows a domain error as a general form error', function () {
    $this->from(route('accounts.index'))->post(route('accounts.store'), [
        'name' => 'Visa',
        'type' => 'credit_card',
        'opening_balance' => '0',
        'counts_as_available' => true,
        'cutoff_day' => '20',
        'payment_due_day' => '10',
        'alert_days_before' => '5',
    ])->assertRedirect(route('accounts.index'))
        ->assertSessionHasErrors(['form' => 'Una tarjeta de crédito nunca cuenta como dinero disponible.']);

    expect(Account::count())->toBe(0);
});

it('edits the name and counts_as_available, never the type', function () {
    $account = makeAccount('Banco', AccountType::Savings, '10');

    $this->put(route('accounts.update', $account), [
        'name' => 'Banco principal',
        'counts_as_available' => false,
        'type' => 'credit_card',
        'opening_balance' => '999',
    ])->assertRedirect(route('accounts.index'))->assertSessionHasNoErrors();

    $account->refresh();

    expect($account->name)->toBe('Banco principal')
        ->and($account->counts_as_available)->toBeFalse()
        ->and($account->type)->toBe(AccountType::Savings)
        ->and($account->opening_balance_cents)->toBe(1000);
});

it('schedules a card billing change for next month', function () {
    $card = makeCard('Visa', '0', 20, 10, 5);

    $this->put(route('accounts.update', $card), [
        'name' => 'Visa',
        'cutoff_day' => '25',
        'payment_due_day' => '15',
        'alert_days_before' => '3',
    ])->assertRedirect(route('accounts.index'))->assertSessionHasNoErrors();

    $rules = $card->billingRules()->orderBy('effective_from')->get();

    expect($rules)->toHaveCount(2)
        ->and($rules[0]->payment_due_day)->toBe(10)
        ->and($rules[1]->effective_from->toDateString())->toBe('2026-12-01')
        ->and($rules[1]->cutoff_day)->toBe(25)
        ->and($rules[1]->payment_due_day)->toBe(15)
        ->and($rules[1]->alert_days_before)->toBe(3);
});

it('archives and unarchives an account', function () {
    $account = makeAccount('Banco', AccountType::Savings, '10');

    $this->post(route('accounts.archive', $account))->assertRedirect(route('accounts.index'));
    expect($account->fresh()->isArchived())->toBeTrue();

    $this->post(route('accounts.unarchive', $account))->assertRedirect(route('accounts.index'));
    expect($account->fresh()->isArchived())->toBeFalse()
        ->and(app(BalanceService::class)->balanceCents($account))->toBe(1000);
});

it('creates a credit card with an initial debt or an initial credit in favour', function (?string $side, string $amount, int $stored) {
    $this->post(route('accounts.store'), array_filter([
        'name' => 'Visa',
        'type' => 'credit_card',
        'opening_balance' => $amount,
        'card_balance_side' => $side,
        'cutoff_day' => '20',
        'payment_due_day' => '10',
        'alert_days_before' => '5',
    ], fn ($value) => $value !== null))->assertSessionHasNoErrors();

    $card = Account::sole();

    expect($card->opening_balance_cents)->toBe($stored)
        ->and(app(BalanceService::class)->debtCents($card))->toBe(-$stored);
})->with([
    'debt (default)' => [null, '120.50', -12050],
    'debt' => ['debt', '120.50', -12050],
    'credit in favour' => ['credit', '30', 3000],
    'zero debt' => ['debt', '0', 0],
    'zero credit' => ['credit', '0', 0],
]);

it('rejects a negative amount and an unknown side on a card', function () {
    $card = ['name' => 'Visa', 'type' => 'credit_card', 'cutoff_day' => '20', 'payment_due_day' => '10', 'alert_days_before' => '5'];

    $this->post(route('accounts.store'), [...$card, 'opening_balance' => '-5', 'card_balance_side' => 'credit'])
        ->assertSessionHasErrors('opening_balance');
    $this->post(route('accounts.store'), [...$card, 'opening_balance' => '5', 'card_balance_side' => 'both'])
        ->assertSessionHasErrors(['card_balance_side' => 'El valor seleccionado en saldo inicial de la tarjeta no es válido.']);

    expect(Account::count())->toBe(0);
});

it('ignores the card balance side on other accounts', function () {
    $this->post(route('accounts.store'), [
        'name' => 'Banco', 'type' => 'savings', 'opening_balance' => '25', 'card_balance_side' => 'credit',
    ])->assertSessionHasNoErrors();

    expect(Account::sole()->opening_balance_cents)->toBe(2500);
});
