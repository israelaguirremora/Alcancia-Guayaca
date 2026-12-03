<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| Second isolation layer: the database itself rejects linking rows of
| different users (composite foreign keys (column, user_id) -> (id, user_id))
| and keeps names unique per user. Direct inserts, no application code.
*/

function rawAccount(int $userId, string $name = 'Banco', string $type = 'savings', ?string $archivedAt = null): int
{
    return DB::table('accounts')->insertGetId([
        'user_id' => $userId, 'name' => $name, 'type' => $type, 'opening_balance_cents' => 0,
        'counts_as_available' => $type !== 'credit_card', 'archived_at' => $archivedAt,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function rawCategory(int $userId, string $name = 'Hogar', ?int $parentId = null, string $kind = 'expense', ?string $archivedAt = null): int
{
    return DB::table('categories')->insertGetId([
        'user_id' => $userId, 'name' => $name, 'kind' => $kind, 'parent_id' => $parentId,
        'archived_at' => $archivedAt, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function rawTransaction(int $userId, int $accountId, ?int $categoryId = null): int
{
    return DB::table('transactions')->insertGetId([
        'user_id' => $userId, 'account_id' => $accountId, 'category_id' => $categoryId, 'type' => 'expense',
        'amount_cents' => 100, 'occurred_on' => '2026-12-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function rawTemplate(int $userId, ?int $accountId = null, ?int $categoryId = null): int
{
    return DB::table('payment_templates')->insertGetId([
        'user_id' => $userId, 'name' => 'Agua', 'kind' => 'expense', 'recurrence' => 'monthly',
        'starts_on' => '2026-12-01', 'day_from' => 15, 'day_to' => 15, 'amount_mode' => 'fixed',
        'amount_min_cents' => 100, 'account_id' => $accountId, 'category_id' => $categoryId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/**
 * A failing statement aborts the surrounding test transaction in
 * PostgreSQL: run it in a savepoint so the test can go on.
 */
function inSavepoint(Closure $statement): Closure
{
    return fn () => DB::transaction($statement);
}

beforeEach(function () {
    $this->a = User::factory()->create()->id;
    $this->b = User::factory()->create()->id;
});

it('rejects a movement of A on an account or a category of B', function () {
    $accountA = rawAccount($this->a);
    $accountB = rawAccount($this->b);
    $categoryB = rawCategory($this->b);

    expect(inSavepoint(fn () => rawTransaction($this->a, $accountB)))->toThrow(QueryException::class)
        ->and(inSavepoint(fn () => rawTransaction($this->a, $accountA, $categoryB)))->toThrow(QueryException::class);

    expect(rawTransaction($this->a, $accountA))->toBeInt();
});

it('rejects a card billing rule of A on a card of B', function () {
    $cardB = rawAccount($this->b, 'Visa', 'credit_card');

    expect(inSavepoint(fn () => DB::table('card_billing_rules')->insert([
        'user_id' => $this->a, 'account_id' => $cardB, 'cutoff_day' => 1, 'payment_due_day' => 10,
        'alert_days_before' => 3, 'effective_from' => '2026-12-01', 'created_at' => now(), 'updated_at' => now(),
    ])))->toThrow(QueryException::class);
});

it('rejects a template of A with an account or a category of B', function () {
    expect(inSavepoint(fn () => rawTemplate($this->a, rawAccount($this->b))))->toThrow(QueryException::class)
        ->and(inSavepoint(fn () => rawTemplate($this->a, null, rawCategory($this->b))))->toThrow(QueryException::class);
});

it('rejects an occurrence of A on a template or a movement of B', function () {
    $templateA = rawTemplate($this->a);
    $templateB = rawTemplate($this->b);
    $movementB = rawTransaction($this->b, rawAccount($this->b));

    $occurrence = fn (int $templateId, ?int $transactionId) => DB::table('payment_occurrences')->insert([
        'user_id' => $this->a, 'payment_template_id' => $templateId, 'period' => '2026-12-01',
        'transaction_id' => $transactionId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(inSavepoint(fn () => $occurrence($templateB, null)))->toThrow(QueryException::class)
        ->and(inSavepoint(fn () => $occurrence($templateA, $movementB)))->toThrow(QueryException::class);
});

it('rejects a subcategory of A under a category of B', function () {
    expect(inSavepoint(fn () => rawCategory($this->a, 'Luz', rawCategory($this->b))))->toThrow(QueryException::class);
});

it('keeps names unique per user among active rows', function () {
    rawAccount($this->a, 'Efectivo', 'cash');
    rawAccount($this->b, 'Efectivo', 'cash');
    rawCategory($this->a, 'Otros');
    rawCategory($this->b, 'Otros');
    rawCategory($this->a, 'Otros', null, 'income');
    rawAccount($this->a, 'Efectivo', 'cash', now()->toDateTimeString());

    expect(inSavepoint(fn () => rawAccount($this->a, ' efectivo ', 'cash')))->toThrow(QueryException::class)
        ->and(inSavepoint(fn () => rawCategory($this->a, 'OTROS')))->toThrow(QueryException::class);
});

it('keeps the template when its category is deleted, only nulling the link', function () {
    $category = rawCategory($this->a);
    $template = rawTemplate($this->a, null, $category);

    DB::table('categories')->where('id', $category)->delete();

    $row = DB::table('payment_templates')->find($template);

    expect($row->category_id)->toBeNull()
        ->and($row->user_id)->toBe($this->a);
});
