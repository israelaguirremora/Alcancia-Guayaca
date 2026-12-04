<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| Database rules of refunds (raw SQL, bypassing TransactionService).
| PostgreSQL tests CHECK constraints in name order, so a refund with a
| category or a nature trips the older checks first.
*/

/**
 * @param  array<string, mixed>  $values
 */
function insertRow(array $values): int
{
    $row = [
        'type' => 'expense',
        'amount_cents' => 100,
        'occurred_on' => '2026-11-10',
        'created_at' => now(),
        'updated_at' => now(),
        ...$values,
    ];

    return DB::table('transactions')->insertGetId($row);
}

beforeEach(function () {
    $this->account = makeAccount('Banco', AccountType::Savings);
    $this->base = ['user_id' => $this->account->user_id, 'account_id' => $this->account->id];
    $this->expenseId = insertRow($this->base);
});

it('accepts a refund linked to an expense of the same user', function () {
    insertRow([...$this->base, 'type' => 'refund', 'refund_of_id' => $this->expenseId]);

    expect(DB::table('transactions')->where('type', 'refund')->count())->toBe(1);
});

it('rejects malformed refunds', function (Closure $values, string $constraint) {
    expect(fn () => insertRow([...$this->base, ...$values()]))->toThrow(QueryException::class, $constraint);
})->with([
    'refund without expense' => [fn () => ['type' => 'refund'], 'transactions_refund_shape_check'],
    'refund with category' => [fn () => ['type' => 'refund', 'refund_of_id' => test()->expenseId, 'category_id' => makeCategory('Comida', CategoryKind::Expense)->id], 'transactions_no_category_on_transfer_check'],
    'refund with transfer_id' => [fn () => ['type' => 'refund', 'refund_of_id' => test()->expenseId, 'transfer_id' => '0b0c7a4e-4d1c-4b8e-9f3a-2f1d6c5b7a90'], 'transactions_refund_shape_check'],
    'refund with nature' => [fn () => ['type' => 'refund', 'refund_of_id' => test()->expenseId, 'nature' => 'want'], 'transactions_nature_only_expense_check'],
    'link on another type' => [fn () => ['type' => 'expense', 'refund_of_id' => test()->expenseId], 'transactions_refund_of_only_refund_check'],
    'refund of itself' => [fn () => ['id' => 900001, 'type' => 'refund', 'refund_of_id' => 900001], 'transactions_refund_not_self_check'],
    'unknown type' => [fn () => ['type' => 'rebate'], 'transactions_type_check'],
]);

it('rejects a refund that points to a movement of another user', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $account = makeAccount('Banco de otro', AccountType::Savings);

    expect(fn () => insertRow(['user_id' => $other->id, 'account_id' => $account->id, 'type' => 'refund', 'refund_of_id' => $this->expenseId]))
        ->toThrow(QueryException::class, 'transactions_refund_of_id_user_id_foreign');
});

it('does not physically delete an expense that has refunds', function () {
    insertRow([...$this->base, 'type' => 'refund', 'refund_of_id' => $this->expenseId]);

    expect(fn () => DB::table('transactions')->where('id', $this->expenseId)->delete())
        ->toThrow(QueryException::class, 'transactions_refund_of_id_user_id_foreign');
});
