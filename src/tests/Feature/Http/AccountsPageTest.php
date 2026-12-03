<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CardBillingService;
use App\Finance\TransactionService;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeGuayaquil('2026-11-05 09:00');
    $this->actingAs(User::factory()->create());
});

it('shows formatted balances, totals and card rules', function () {
    $bank = makeAccount('Banco', AccountType::Savings, '1234.5');
    makeAccount('Sobregiro', AccountType::Checking, '-10');
    makeAccount('Fondo', AccountType::Investment, '5000');
    $old = makeAccount('Vieja', AccountType::Checking, '300');
    app(AccountService::class)->archive($old);
    $card = makeCard('Visa', '200', 20, 10, 3);
    app(TransactionService::class)->recordTransfer($bank, $card, money('250'), '2026-11-04');
    app(CardBillingService::class)->scheduleChange($card, 25, 15, 5);

    $this->get(route('accounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('accounts/index')
            ->has('accounts', 5)
            // Available: Banco 984.50 + Sobregiro -10.00 (investment, archived and card excluded).
            ->where('totals.available_formatted', '974.50')
            // Card: 200 debt - 250 payment = -50 (money in favour).
            ->where('totals.card_debt_formatted', '-50.00')
            ->where('accounts', fn ($accounts) => collect($accounts)->firstWhere('name', 'Banco')['balance_formatted'] === '984.50')
            ->where('nextChangeEffectiveLabel', '1 de diciembre de 2026')
            ->where('accounts', function ($accounts) {
                $visa = collect($accounts)->firstWhere('name', 'Visa');

                return $visa['card']['debt_label'] === 'Saldo a favor'
                    && $visa['card']['debt_formatted'] === '50.00'
                    && $visa['card']['current_rule'] === ['cutoff_day' => 20, 'payment_due_day' => 10, 'alert_days_before' => 3]
                    && $visa['card']['pending_rule']['payment_due_day'] === 15
                    && $visa['card']['pending_rule']['effective_from_label'] === '1 de diciembre de 2026'
                    && $visa['card']['next_payment_label'] === '10 de noviembre de 2026'
                    && $visa['card']['days_until_payment'] === 5;
            }));
});

it('sends every amount already formatted with two decimals', function () {
    makeAccount('Banco', AccountType::Savings, '1000000');
    makeAccount('Efectivo', AccountType::Cash, '0.5');
    makeCard('Visa', '75');

    $this->get(route('accounts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('accounts/index')
            ->where('totals.available_formatted', '1,000,000.50')
            ->where('totals.card_debt_formatted', '75.00')
            ->where('accounts', function ($accounts) {
                foreach ($accounts as $account) {
                    if (preg_match('/^-?\d{1,3}(,\d{3})*\.\d{2}$/', $account['balance_formatted']) !== 1) {
                        return false;
                    }

                    if ($account['card'] && preg_match('/^\d{1,3}(,\d{3})*\.\d{2}$/', $account['card']['debt_formatted']) !== 1) {
                        return false;
                    }
                }

                return true;
            }));
});
