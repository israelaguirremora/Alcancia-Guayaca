<?php

use App\Finance\AccountType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function insertTransaction(int $accountId, string $type, int $amount, ?string $nature = null, ?string $transferId = null): void
{
    DB::insert(
        'INSERT INTO transactions (user_id, account_id, type, amount_cents, occurred_on, nature, transfer_id, created_at, updated_at)
         VALUES ((SELECT user_id FROM accounts WHERE id = ?), ?, ?, ?, ?, ?, ?, now(), now())',
        [$accountId, $accountId, $type, $amount, '2026-11-10', $nature, $transferId],
    );
}

it('accepts a valid row inserted with raw SQL', function () {
    $account = makeAccount('Banco', AccountType::Savings);

    insertTransaction($account->id, 'expense', 100, 'want');

    expect(DB::table('transactions')->count())->toBe(1);
});

it('rejects invalid rows inserted with raw SQL', function (string $type, int $amount, ?string $nature, ?string $transferId, string $constraint) {
    $account = makeAccount('Banco', AccountType::Savings);

    expect(fn () => insertTransaction($account->id, $type, $amount, $nature, $transferId))
        ->toThrow(QueryException::class, $constraint);
})->with([
    'zero amount' => ['expense', 0, null, null, 'transactions_amount_positive_check'],
    'nature on an income' => ['income', 100, 'want', null, 'transactions_nature_only_expense_check'],
    'transfer_id on an expense' => ['expense', 100, null, '0b0c7a4e-4d1c-4b8e-9f3a-2f1d6c5b7a90', 'transactions_transfer_id_check'],
]);
