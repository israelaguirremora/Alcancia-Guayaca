<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\FinanceException;
use App\Models\Account;
use App\Models\User;

beforeEach(function () {
    freezeGuayaquil('2026-11-15 12:00');
    $this->accounts = app(AccountService::class);
});

it('rejects an active account with the same name and type, ignoring case and spaces', function () {
    makeAccount('Banco Demo', AccountType::Savings);

    expect(fn () => makeAccount('  banco DEMO ', AccountType::Savings))
        ->toThrow(FinanceException::class, 'Ya existe una cuenta activa con ese nombre y tipo.');

    expect(Account::count())->toBe(1);
});

it('allows the same name with another type or when the other account is archived', function () {
    $old = makeAccount('Banco Demo', AccountType::Savings);
    makeAccount('Banco Demo', AccountType::Checking);
    $this->accounts->archive($old);

    makeAccount('Banco Demo', AccountType::Savings);

    expect(Account::count())->toBe(3);
});

it('rejects unarchiving an account whose name and type are taken', function () {
    $old = makeAccount('Banco Demo', AccountType::Savings);
    $this->accounts->archive($old);
    makeAccount('banco demo', AccountType::Savings);

    expect(fn () => $this->accounts->unarchive($old))
        ->toThrow(FinanceException::class, 'Ya existe una cuenta activa con ese nombre y tipo.');

    expect($old->fresh()->isArchived())->toBeTrue();
});

it('rejects renaming to a taken name but allows renaming an account to itself', function () {
    makeAccount('Banco Demo', AccountType::Savings);
    $other = makeAccount('Otra', AccountType::Savings);

    expect(fn () => $this->accounts->rename($other, 'BANCO demo'))
        ->toThrow(FinanceException::class, 'Ya existe una cuenta activa con ese nombre y tipo.');

    $this->accounts->rename($other, ' OTRA ');

    expect($other->fresh()->name)->toBe('OTRA');
});

it('shows the duplicate name message as a field error on create and update', function () {
    $this->actingAs(User::factory()->create());
    makeAccount('Banco Demo', AccountType::Savings);
    $other = makeAccount('Otra', AccountType::Savings);

    $this->post(route('accounts.store'), [
        'name' => 'banco demo',
        'type' => 'savings',
        'opening_balance' => '0',
    ])->assertSessionHasErrors(['name' => 'Ya existe una cuenta activa con ese nombre y tipo.']);

    $this->put(route('accounts.update', $other), [
        'name' => 'Banco Demo',
        'counts_as_available' => true,
    ])->assertSessionHasErrors(['name' => 'Ya existe una cuenta activa con ese nombre y tipo.']);

    expect(Account::count())->toBe(2);
});
