<?php

use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\FinanceException;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\ScheduledPaymentService;
use App\Finance\TemplateData;
use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Models\Category;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Transfer fees: a separate expense row (fee_of_id) on the parent's source
| account, managed only through its parent.
*/

function feeRowOf(Transaction $parent): ?Transaction
{
    return Transaction::query()->where('fee_of_id', $parent->id)->first();
}

beforeEach(function () {
    freezeGuayaquil('2026-12-05 10:00');
    $this->movements = app(TransactionService::class);
    $this->main = makeAccount('Cuenta principal', AccountType::Savings, '1000');
    $this->trust = makeAccount('Fideicomiso', AccountType::Investment, '0');
});

// --- Create ---

it('charges amount + fee to the source and credits only the amount to the destination', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', 'Aporte', money('0.25'));

    $fee = feeRowOf($transfer->out);

    expect(balanceOf($this->main))->toBe(89975)
        ->and(balanceOf($this->trust))->toBe(10000)
        ->and($fee->type)->toBe(TransactionType::Expense)
        ->and($fee->account_id)->toBe($this->main->id)
        ->and($fee->amount_cents)->toBe(25)
        ->and($fee->occurred_on->toDateString())->toBe('2026-12-05')
        ->and($fee->nature)->toBe(Nature::Necessary)
        ->and($fee->note)->toBe(TransactionService::FEE_NOTE)
        ->and($fee->category->name)->toBe('Comisiones bancarias')
        ->and($fee->category->parent_id)->toBeNull();
});

it('creates no fee row when the fee is empty or zero', function (?string $fee) {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, $fee === null ? null : money($fee));

    expect(feeRowOf($transfer->out))->toBeNull()
        ->and(balanceOf($this->main))->toBe(90000);
})->with(['null' => [null], 'zero' => ['0'], 'zero with decimals' => ['0.00']]);

it('charges the fee of an expense to its account (a card: the debt grows)', function () {
    $card = makeCard('Visa');

    $expense = $this->movements->recordExpense($card, null, money('40'), '2026-12-05', Nature::Necessary, null, money('1.50'));

    expect(feeRowOf($expense)->account_id)->toBe($card->id)
        ->and(balanceOf($card))->toBe(-4150);
});

it('rejects a payment whose amount + fee leaves the source below zero, saving nothing', function () {
    $low = makeAccount('Ahorro chico', AccountType::Savings, '100');

    expect(fn () => $this->movements->recordTransfer($low, $this->trust, money('100'), '2026-12-05', null, money('0.25')))
        ->toThrow(FinanceException::class, 'Saldo insuficiente en «Ahorro chico»');

    expect(Transaction::count())->toBe(0)
        ->and(balanceOf($low))->toBe(10000);
});

// --- Edit the parent ---

it('changes, removes and adds the fee when editing a transfer', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));

    $this->movements->updateTransfer($transfer->out, $this->main, $this->trust, money('100'), '2026-12-05', null, money('0.50'));
    expect(feeRowOf($transfer->out)->amount_cents)->toBe(50)
        ->and(Transaction::withTrashed()->whereNotNull('fee_of_id')->count())->toBe(1);

    $this->movements->updateTransfer($transfer->out, $this->main, $this->trust, money('100'), '2026-12-05', null, null);
    expect(feeRowOf($transfer->out))->toBeNull()
        ->and(Transaction::onlyTrashed()->whereNotNull('fee_of_id')->count())->toBe(1)
        ->and(balanceOf($this->main))->toBe(90000);

    // A soft-deleted fee does not block a new one.
    $this->movements->updateTransfer($transfer->out, $this->main, $this->trust, money('100'), '2026-12-05', null, money('0.30'));
    expect(feeRowOf($transfer->out)->amount_cents)->toBe(30)
        ->and(balanceOf($this->main))->toBe(89970);
});

it('moves the fee with the source account and the date of its parent', function () {
    $other = makeAccount('Otra cuenta', AccountType::Savings, '500');
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));

    $this->movements->updateTransfer($transfer->out, $other, $this->trust, money('100'), '2026-12-01', null, money('0.25'));

    $fee = feeRowOf($transfer->out);

    expect($fee->account_id)->toBe($other->id)
        ->and($fee->occurred_on->toDateString())->toBe('2026-12-01')
        ->and(balanceOf($this->main))->toBe(100000)
        ->and(balanceOf($other))->toBe(39975);
});

it('propagates account and date of an expense to its fee and updates its amount', function () {
    $other = makeAccount('Otra cuenta', AccountType::Savings, '500');
    $expense = $this->movements->recordExpense($this->main, null, money('40'), '2026-12-05', Nature::Necessary, null, money('0.25'));

    $this->movements->update($expense, $other, null, money('40'), '2026-12-03', Nature::Necessary, null, money('0.40'));

    $fee = feeRowOf($expense);

    expect($fee->account_id)->toBe($other->id)
        ->and($fee->occurred_on->toDateString())->toBe('2026-12-03')
        ->and($fee->amount_cents)->toBe(40)
        ->and(balanceOf($other))->toBe(45960);
});

// --- Delete the parent ---

it('deletes the fee with its transfer and with its expense', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));
    $expense = $this->movements->recordExpense($this->main, null, money('40'), '2026-12-05', Nature::Necessary, null, money('0.10'));

    $this->movements->delete($transfer->in);
    $this->movements->delete($expense);

    expect(Transaction::count())->toBe(0)
        ->and(Transaction::onlyTrashed()->whereNotNull('fee_of_id')->count())->toBe(2)
        ->and(balanceOf($this->main))->toBe(100000);
});

// --- A fee row on its own ---

it('rejects editing or deleting a fee row directly', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));
    $fee = feeRowOf($transfer->out);

    expect(fn () => $this->movements->update($fee, $this->main, null, money('1'), '2026-12-05', Nature::Necessary))
        ->toThrow(FinanceException::class, TransactionService::FEE_LOCKED)
        ->and(fn () => $this->movements->delete($fee))
        ->toThrow(FinanceException::class, TransactionService::FEE_LOCKED);

    expect($fee->fresh()->amount_cents)->toBe(25)
        ->and($fee->fresh()->trashed())->toBeFalse();
});

it('never refunds a fee row and refunds only the principal of its parent', function () {
    $expense = $this->movements->recordExpense($this->main, null, money('40'), '2026-12-05', Nature::Necessary, null, money('0.25'));
    $fee = feeRowOf($expense);

    expect(fn () => $this->movements->recordRefund($fee, $this->main, money('0.25'), '2026-12-05'))
        ->toThrow(FinanceException::class, TransactionService::FEE_NOT_REFUNDABLE)
        ->and($this->movements->refundableCents($expense))->toBe(4000)
        ->and(fn () => $this->movements->recordRefund($expense, $this->main, money('40.25'), '2026-12-05'))
        ->toThrow(FinanceException::class, 'El reembolso supera lo reembolsable (40.00).');
});

it('never chains fees', function () {
    $expense = $this->movements->recordExpense($this->main, null, money('40'), '2026-12-05', Nature::Necessary, null, money('0.25'));
    $fee = feeRowOf($expense);

    // Through the public API: a fee row cannot be edited, so it cannot get a fee.
    expect(fn () => $this->movements->update($fee, $this->main, null, money('0.25'), '2026-12-05', Nature::Necessary, null, money('0.10')))
        ->toThrow(FinanceException::class, TransactionService::FEE_LOCKED);

    // The internal guard as well.
    $sync = (new ReflectionClass(TransactionService::class))->getMethod('syncFee');
    expect(fn () => $sync->invoke($this->movements, $fee, money('0.10')))
        ->toThrow(FinanceException::class, TransactionService::FEE_CHAIN);

    expect(Transaction::query()->whereNotNull('fee_of_id')->count())->toBe(1);
});

it('rejects a fee on an income', function () {
    $income = $this->movements->recordIncome($this->main, null, money('10'), '2026-12-05');

    expect(fn () => $this->movements->update($income, $this->main, null, money('10'), '2026-12-05', null, null, money('0.25')))
        ->toThrow(FinanceException::class, TransactionService::FEE_NOT_ALLOWED);
});

// --- Category ---

it('creates «Comisiones bancarias» on first use and reuses it after', function () {
    expect(Category::query()->where('name', 'Comisiones bancarias')->exists())->toBeFalse();

    $first = $this->movements->recordTransfer($this->main, $this->trust, money('10'), '2026-12-05', null, money('0.25'));
    $second = $this->movements->recordTransfer($this->main, $this->trust, money('10'), '2026-12-05', null, money('0.25'));

    expect(Category::query()->where('name', 'Comisiones bancarias')->count())->toBe(1)
        ->and(feeRowOf($first->out)->category_id)->toBe(feeRowOf($second->out)->category_id);
});

it('reuses an active category with the same normalized name at any level, preferring a root', function () {
    $taxes = makeCategory('Impuestos, multas y comisiones', CategoryKind::Expense);
    $child = app(CategoryService::class)->create('comisiones BANCARIAS', CategoryKind::Expense, $taxes);

    expect(app(CategoryService::class)->feeCategory()->id)->toBe($child->id);

    $root = makeCategory('COMISIONES bancarias', CategoryKind::Expense);

    expect(app(CategoryService::class)->feeCategory()->id)->toBe($root->id);
});

it('ignores an archived or renamed fee category and creates a new one', function () {
    $archived = makeCategory('Comisiones bancarias', CategoryKind::Expense);
    app(CategoryService::class)->archive($archived);

    $fresh = app(CategoryService::class)->feeCategory();
    expect($fresh->id)->not->toBe($archived->id)
        ->and($fresh->isArchived())->toBeFalse();

    app(CategoryService::class)->rename($fresh, 'Gastos del banco');

    expect(app(CategoryService::class)->feeCategory()->id)->not->toBe($fresh->id);
});

// --- Scheduled payments ---

it('stores the default fee of a template and none for an income', function () {
    $scheduled = app(ScheduledPaymentService::class);
    $base = [
        'name' => 'Seguro', 'kind' => 'expense', 'recurrence' => 'monthly', 'startsOn' => '2026-12-01',
        'dayFrom' => 15, 'dayTo' => 15, 'durationValue' => null, 'durationUnit' => null,
        'amountMode' => 'fixed', 'amountMin' => Money::parse('45'), 'amountMax' => null,
    ];

    $expense = $scheduled->create(new TemplateData(...[...$base, 'feeAmount' => money('0.25')]));
    $zero = $scheduled->create(new TemplateData(...[...$base, 'name' => 'Sin comisión', 'feeAmount' => money('0')]));

    expect($expense->fee_amount_cents)->toBe(25)
        ->and($zero->fee_amount_cents)->toBeNull()
        ->and(fn () => $scheduled->create(new TemplateData(...[...$base, 'name' => 'Sueldo', 'kind' => 'income', 'dayFrom' => 1, 'dayTo' => 5, 'feeAmount' => money('0.25')])))
        ->toThrow(FinanceException::class, ScheduledPaymentService::FEE_ON_INCOME);
});

// --- Isolation ---

it('keeps fee rows of each user invisible to the other', function () {
    $this->movements->recordTransfer($this->main, $this->trust, money('10'), '2026-12-05', null, money('0.25'));
    $mine = Transaction::query()->whereNotNull('fee_of_id')->pluck('id');

    $other = User::factory()->create();
    $this->actingAs($other);
    $bank = makeAccount('Banco B', AccountType::Savings, '100');
    $fund = makeAccount('Fondo B', AccountType::Investment, '0');
    $this->movements->recordTransfer($bank, $fund, money('10'), '2026-12-05', null, money('0.50'));
    $theirs = Transaction::query()->whereNotNull('fee_of_id')->pluck('id');

    // Both users have fee rows before comparing.
    expect($mine)->toHaveCount(1)
        ->and($theirs)->toHaveCount(1)
        ->and($theirs->intersect($mine))->toBeEmpty()
        ->and(Transaction::query()->whereKey($mine)->exists())->toBeFalse()
        ->and(Transaction::acrossAllUsers()->whereNotNull('fee_of_id')->count())->toBe(2);
});

// --- Database rules (raw SQL) ---

describe('database', function () {
    beforeEach(function () {
        $this->base = [
            'user_id' => $this->main->user_id,
            'account_id' => $this->main->id,
            'type' => 'expense',
            'amount_cents' => 100,
            'occurred_on' => '2026-12-05',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $this->parentId = DB::table('transactions')->insertGetId($this->base);
    });

    it('accepts a fee row linked to a movement of the same user', function () {
        DB::table('transactions')->insert([...$this->base, 'fee_of_id' => $this->parentId]);

        expect(DB::table('transactions')->whereNotNull('fee_of_id')->count())->toBe(1);
    });

    it('rejects malformed fee rows', function (Closure $values, string $constraint) {
        expect(fn () => DB::table('transactions')->insert([...$this->base, ...$values()]))
            ->toThrow(QueryException::class, $constraint);
    })->with([
        'fee that is not an expense' => [fn () => ['type' => 'income', 'nature' => null, 'fee_of_id' => test()->parentId], 'transactions_fee_only_expense_check'],
        'fee of itself' => [fn () => ['id' => 900001, 'fee_of_id' => 900001], 'transactions_fee_not_self_check'],
        'fee of a missing movement' => [fn () => ['fee_of_id' => 999999], 'transactions_fee_of_id_user_id_foreign'],
    ]);

    it('allows one active fee per parent; a soft-deleted one does not count', function () {
        $first = DB::table('transactions')->insertGetId([...$this->base, 'fee_of_id' => $this->parentId]);

        // In a savepoint: a failed statement aborts the enclosing transaction.
        expect(fn () => DB::transaction(fn () => DB::table('transactions')->insert([...$this->base, 'fee_of_id' => $this->parentId])))
            ->toThrow(QueryException::class, 'transactions_fee_of_id_active_unique');

        DB::table('transactions')->where('id', $first)->update(['deleted_at' => now()]);
        DB::table('transactions')->insert([...$this->base, 'fee_of_id' => $this->parentId]);

        expect(DB::table('transactions')->where('fee_of_id', $this->parentId)->count())->toBe(2);
    });

    it('rejects a fee that points to a movement of another user', function () {
        $owner = auth()->user();
        $other = User::factory()->create();
        $this->actingAs($other);
        $theirAccount = makeAccount('Banco de otro', AccountType::Savings);
        $this->actingAs($owner);

        expect(fn () => DB::transaction(fn () => DB::table('transactions')->insert([
            ...$this->base,
            'user_id' => $other->id,
            'account_id' => $theirAccount->id,
            'fee_of_id' => $this->parentId,
        ])))->toThrow(QueryException::class, 'transactions_fee_of_id_user_id_foreign');
        expect(DB::table('transactions')->whereNotNull('fee_of_id')->count())->toBe(0);
    });

    it('cascades a physical delete of the parent to its fee', function () {
        DB::table('transactions')->insert([...$this->base, 'fee_of_id' => $this->parentId]);

        DB::table('transactions')->where('id', $this->parentId)->delete();

        expect(DB::table('transactions')->count())->toBe(0);
    });

    it('checks the default fee of a template', function (array $values, string $constraint) {
        $row = [
            'user_id' => $this->main->user_id, 'name' => 'X', 'kind' => 'expense', 'recurrence' => 'monthly',
            'starts_on' => '2026-12-01', 'day_from' => 15, 'day_to' => 15, 'amount_mode' => 'fixed',
            'amount_min_cents' => 100, 'created_at' => now(), 'updated_at' => now(), ...$values,
        ];

        expect(fn () => DB::table('payment_templates')->insert($row))->toThrow(QueryException::class, $constraint);
    })->with([
        'zero' => [['fee_amount_cents' => 0], 'payment_templates_fee_amount_positive_check'],
        'on an income' => [['kind' => 'income', 'day_from' => 1, 'day_to' => 5, 'fee_amount_cents' => 25], 'payment_templates_no_fee_on_income_check'],
    ]);
});

// --- Migration ---

it('rolls the migration back and forward on a database with data', function () {
    $transfer = $this->movements->recordTransfer($this->main, $this->trust, money('100'), '2026-12-05', null, money('0.25'));
    $template = app(ScheduledPaymentService::class)->create(new TemplateData(
        name: 'Seguro', kind: 'expense', recurrence: 'monthly', startsOn: '2026-12-01', dayFrom: 15, dayTo: 15,
        durationValue: null, durationUnit: null, amountMode: 'fixed', amountMin: money('45'), amountMax: null,
        feeAmount: money('0.25'),
    ));
    $rows = DB::table('transactions')->count();

    Artisan::call('migrate:rollback', ['--step' => 1]);

    // The fee row stays as a plain expense; only the link and the column go.
    expect(Schema::hasColumn('transactions', 'fee_of_id'))->toBeFalse()
        ->and(Schema::hasColumn('payment_templates', 'fee_amount_cents'))->toBeFalse()
        ->and(DB::table('transactions')->count())->toBe($rows)
        ->and(balanceOf($this->main))->toBe(89975);

    Artisan::call('migrate');

    expect(Schema::hasColumn('transactions', 'fee_of_id'))->toBeTrue()
        ->and(DB::table('transactions')->whereNotNull('fee_of_id')->count())->toBe(0)
        ->and(PaymentTemplate::query()->whereKey($template->id)->value('fee_amount_cents'))->toBeNull()
        ->and(DB::table('transactions')->where('id', $transfer->out->id)->exists())->toBeTrue();
});
