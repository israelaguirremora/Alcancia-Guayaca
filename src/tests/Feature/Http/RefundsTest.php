<?php

use App\Finance\AccountService;
use App\Finance\AccountType;
use App\Finance\CategoryKind;
use App\Finance\CategoryService;
use App\Finance\Nature;
use App\Finance\TransactionService;
use App\Finance\TransactionType;
use App\Http\Requests\Finance\UpdateMovementRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeGuayaquil('2026-12-02 10:00');
    $this->actingAs(User::factory()->create());
    $this->movements = app(TransactionService::class);
    $this->bank = makeAccount('Banco', AccountType::Savings, '500');
    $this->food = makeCategory('Comida', CategoryKind::Expense);
    $this->expense = $this->movements->recordExpense($this->bank, $this->food, money('100'), '2026-11-20', Nature::Want, 'Cena');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function refundPayload(array $overrides = []): array
{
    return [
        'refund_of_id' => test()->expense->id,
        'account_id' => test()->bank->id,
        'amount' => '30',
        'occurred_on' => '2026-12-01',
        'note' => 'Devolución',
        ...$overrides,
    ];
}

// --- Store ---

it('stores a refund and redirects back with a toast', function () {
    $this->from(route('movements.index'))
        ->post(route('refunds.store'), refundPayload(['amount' => '30,50']))
        ->assertRedirect(route('movements.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Reembolso registrado.');

    $refund = Transaction::ofType(TransactionType::Refund)->sole();

    expect($refund->refund_of_id)->toBe($this->expense->id)
        ->and($refund->amount_cents)->toBe(3050)
        ->and($refund->note)->toBe('Devolución')
        ->and(balanceOf($this->bank))->toBe(43050);
});

it('reports field errors in Spanish', function (Closure $payload, array $errors) {
    $this->post(route('refunds.store'), $payload())->assertSessionHasErrors($errors);

    expect(Transaction::ofType(TransactionType::Refund)->count())->toBe(0);
})->with([
    'missing fields' => [fn () => [], [
        'refund_of_id' => 'El campo gasto que se reembolsa es obligatorio.',
        'account_id' => 'El campo se devuelve a es obligatorio.',
        'amount' => 'El campo monto es obligatorio.',
        'occurred_on' => 'El campo fecha es obligatorio.',
    ]],
    'missing expense' => [fn () => refundPayload(['refund_of_id' => 999999]), ['refund_of_id' => 'El valor seleccionado en gasto que se reembolsa no existe.']],
    'income' => [fn () => refundPayload(['refund_of_id' => test()->movements->recordIncome(test()->bank, null, money('5'), '2026-11-20')->id]), ['refund_of_id' => 'Solo se pueden reembolsar gastos.']],
    'archived account' => [fn () => refundPayload(['account_id' => app(AccountService::class)->archive(makeAccount('Vieja', AccountType::Cash))->id]), ['account_id' => 'La cuenta "Vieja" está archivada.']],
    'letters in amount' => [fn () => refundPayload(['amount' => '3o']), ['amount']],
    'zero amount' => [fn () => refundPayload(['amount' => '0']), ['amount' => 'El monto debe ser mayor que cero.']],
    'future date' => [fn () => refundPayload(['occurred_on' => '2026-12-03']), ['occurred_on' => 'No se pueden registrar movimientos con fecha futura.']],
]);

it('shows domain errors as a form error, never a 500', function (array $overrides, string $message) {
    $this->from(route('movements.index'))
        ->post(route('refunds.store'), refundPayload($overrides))
        ->assertRedirect(route('movements.index'))
        ->assertSessionHasErrors(['form' => $message]);
})->with([
    'over the remaining' => [['amount' => '100.01'], 'El reembolso supera lo reembolsable (100.00).'],
    'before the expense' => [['occurred_on' => '2026-11-19'], 'El reembolso no puede ser anterior al gasto (20 de noviembre de 2026).'],
]);

// --- Update and delete ---

it('updates amount, destination, date and note of a refund', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    $this->put(route('refunds.update', $refund), ['account_id' => $cash->id, 'amount' => '45', 'occurred_on' => '2026-11-30', 'note' => ''])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Reembolso actualizado.');

    expect($refund->fresh())
        ->account_id->toBe($cash->id)
        ->amount_cents->toBe(4500)
        ->note->toBeNull()
        ->refund_of_id->toBe($this->expense->id);
});

it('never changes the refunded expense and only edits refunds', function () {
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');
    $other = $this->movements->recordExpense($this->bank, null, money('50'), '2026-11-20', Nature::Want);

    $this->put(route('refunds.update', $refund), ['refund_of_id' => $other->id, 'account_id' => $this->bank->id, 'amount' => '30', 'occurred_on' => '2026-11-21'])
        ->assertSessionHasErrors(['refund_of_id' => 'El campo gasto que se reembolsa no aplica en este caso.']);

    $this->put(route('refunds.update', $this->expense), ['account_id' => $this->bank->id, 'amount' => '30', 'occurred_on' => '2026-11-21'])
        ->assertSessionHasErrors(['form' => 'El movimiento no es un reembolso.']);

    $this->put(route('movements.update', $refund), ['account_id' => $this->bank->id, 'amount' => '30', 'occurred_on' => '2026-11-21'])
        ->assertSessionHasErrors(['form' => UpdateMovementRequest::REFUND_MESSAGE]);

    expect($refund->fresh()->refund_of_id)->toBe($this->expense->id);
});

it('deletes a refund through movements.destroy and protects expenses with refunds', function () {
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    $this->delete(route('movements.destroy', $this->expense))
        ->assertSessionHasErrors(['form' => 'Este gasto tiene reembolsos activos. Da de baja primero los reembolsos.']);

    $this->delete(route('movements.destroy', $refund))->assertSessionHasNoErrors();

    expect($refund->fresh()->trashed())->toBeTrue()
        ->and($this->expense->fresh()->trashed())->toBeFalse();
});

// --- Destination archived after the refund (current behavior, documented) ---

it('rejects editing a refund whose destination was archived, even with only the note changed', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $cash, money('30'), '2026-11-21', 'Antes');
    app(AccountService::class)->archive($cash);

    $this->put(route('refunds.update', $refund), ['account_id' => $cash->id, 'amount' => '30', 'occurred_on' => '2026-11-21', 'note' => 'Después'])
        ->assertSessionHasErrors(['account_id' => 'La cuenta "Caja" está archivada.']);

    expect($refund->fresh())
        ->account_id->toBe($cash->id)
        ->note->toBe('Antes');
});

it('moves a refund off an archived destination to an active account', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $cash, money('30'), '2026-11-21');
    app(AccountService::class)->archive($cash);

    $this->put(route('refunds.update', $refund), ['account_id' => $this->bank->id, 'amount' => '30', 'occurred_on' => '2026-11-21', 'note' => ''])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Reembolso actualizado.');

    expect($refund->fresh()->account_id)->toBe($this->bank->id)
        ->and(balanceOf($cash))->toBe(0)
        ->and(balanceOf($this->bank))->toBe(43000);
});

it('deletes a refund whose destination was archived', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $cash, money('30'), '2026-11-21');
    app(AccountService::class)->archive($cash);

    $this->delete(route('movements.destroy', $refund))->assertSessionHasNoErrors();

    expect($refund->fresh()->trashed())->toBeTrue()
        ->and(balanceOf($cash))->toBe(0);
});

it('rejects deleting a refund when the balance guard would leave the archived destination negative', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $cash, money('30'), '2026-11-21');
    $this->movements->recordExpense($cash, null, money('20'), '2026-11-22', Nature::Want);
    app(AccountService::class)->archive($cash);

    $this->delete(route('movements.destroy', $refund))
        ->assertSessionHasErrors(['form' => 'No se puede dar de baja: dejaría «Caja» con saldo negativo.']);

    expect($refund->fresh()->trashed())->toBeFalse()
        ->and(balanceOf($cash))->toBe(1000);
});

it('rejects lowering an expense below what was refunded through the movement form', function () {
    $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-11-21');

    $this->put(route('movements.update', $this->expense), ['account_id' => $this->bank->id, 'amount' => '29', 'nature' => 'want', 'occurred_on' => '2026-11-20'])
        ->assertSessionHasErrors(['form' => 'El monto del gasto no puede ser menor que lo ya reembolsado (30.00).']);
});

// --- Candidates ---

it('lists refundable expenses newest first with server formatted data', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);
    $power = app(CategoryService::class)->create('Luz', CategoryKind::Expense, $home);
    $card = makeCard('Visa');
    $newer = $this->movements->recordExpense($card, $power, money('1234.5'), '2026-12-01', null);
    $sameDay = $this->movements->recordExpense($this->bank, null, money('5'), '2026-12-01', Nature::Want, 'Chicles');
    $done = $this->movements->recordExpense($this->bank, null, money('10'), '2026-11-30', Nature::Want);
    $this->movements->recordRefund($done, $this->bank, money('10'), '2026-11-30');
    $this->movements->recordRefund($this->expense, $this->bank, money('25'), '2026-11-30');
    $deleted = $this->movements->recordExpense($this->bank, null, money('3'), '2026-11-30', Nature::Want);
    $this->movements->delete($deleted);
    $this->movements->recordIncome($this->bank, null, money('9'), '2026-11-30');

    $response = $this->getJson(route('refunds.candidates'))->assertOk();

    expect(collect($response->json('expenses'))->pluck('id')->all())->toBe([$sameDay->id, $newer->id, $this->expense->id])
        ->and($response->json('expenses.1'))->toBe([
            'id' => $newer->id,
            'occurred_on' => '2026-12-01',
            'date_label' => '1 dic 2026',
            'label' => 'Hogar › Luz',
            'category_label' => 'Hogar › Luz',
            'nature_label' => 'Sin clasificar',
            'note' => null,
            'account_id' => $card->id,
            'account_name' => 'Visa',
            'account_archived' => false,
            'amount_formatted' => '1,234.50',
            'remaining_formatted' => '1,234.50',
            'remaining' => '1234.50',
        ])
        ->and($response->json('expenses.0.label'))->toBe('Chicles')
        ->and($response->json('expenses.0.category_label'))->toBe('Sin categoría')
        ->and($response->json('expenses.2.remaining_formatted'))->toBe('75.00');
});

it('searches by note, category, parent category and account, with % and _ literal', function () {
    $home = makeCategory('Hogar', CategoryKind::Expense);
    $power = app(CategoryService::class)->create('Luz', CategoryKind::Expense, $home);
    $wallet = makeAccount('Billetera', AccountType::Cash, '100');
    $byCategory = $this->movements->recordExpense($this->bank, $power, money('5'), '2026-11-25', Nature::Want);
    $byAccount = $this->movements->recordExpense($wallet, null, money('5'), '2026-11-25', Nature::Want);
    $percent = $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-25', Nature::Want, 'Descuento 50% off');
    $underscore = $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-25', Nature::Want, 'Código A_B');
    $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-25', Nature::Want, 'Código AXB 500 off');

    $ids = fn (string $q) => collect($this->getJson(route('refunds.candidates', ['q' => $q]))->json('expenses'))->pluck('id')->sort()->values()->all();

    expect($ids('cena'))->toBe([$this->expense->id])
        ->and($ids('LUZ'))->toBe([$byCategory->id])
        ->and($ids('hogar'))->toBe([$byCategory->id])
        ->and($ids('billet'))->toBe([$byAccount->id])
        ->and($ids('0%'))->toBe([$percent->id])
        ->and($ids('A_B'))->toBe([$underscore->id]);
});

it('returns at most 25 candidates with a constant number of queries', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(route('refunds.candidates'))->assertOk();

        return count(DB::getQueryLog());
    };

    $few = $count();

    foreach (range(1, 30) as $day) {
        $category = makeCategory("Categoría {$day}", CategoryKind::Expense);
        $this->movements->recordExpense($this->bank, $category, money('1'), '2026-11-20', Nature::Want);
    }

    $many = $count();

    expect($this->getJson(route('refunds.candidates'))->json('expenses'))->toHaveCount(25)
        ->and($many)->toBe($few);
});

// --- Movements listing ---

it('lists a refund in its own month linked to its expense, with a hint when the months differ', function () {
    $refund = $this->movements->recordRefund($this->expense, $this->bank, money('30'), '2026-12-01', 'Parte');

    $this->get(route('movements.index'))->assertInertia(fn (Assert $page) => $page
        ->has('movements', 1)
        ->where('movements.0.id', $refund->id)
        ->where('movements.0.kind', 'refund')
        ->where('movements.0.kind_label', 'Reembolso')
        ->where('movements.0.category_label', 'Reembolso de: Comida · 20 nov 2026')
        ->where('movements.0.amount_display', '+30.00')
        ->where('movements.0.refund_hint', 'Reduce el gasto de Noviembre de 2026.')
        ->where('movements.0.nature_label', null)
        ->where('movements.0.edit.type', 'refund')
        ->where('movements.0.edit.account_id', $this->bank->id)
        ->where('movements.0.edit.amount', '30.00')
        ->where('movements.0.refund.id', $this->expense->id)
        // Without this refund, 100.00 is refundable: the most it can be edited to.
        ->where('movements.0.refund.remaining_formatted', '100.00')
        ->where('movements.0.refund.nature_label', 'Gusto'));

    $this->get(route('movements.index', ['mes' => '2026-11']))->assertInertia(fn (Assert $page) => $page
        ->has('movements', 1)
        ->where('movements.0.id', $this->expense->id)
        ->where('movements.0.refunded_label', 'Reembolsado: 30.00')
        ->where('movements.0.has_refunds', true)
        ->where('movements.0.refund.remaining_formatted', '70.00')
        ->where('movements.0.refund.remaining', '70.00'));
});

it('has no hint for a refund in the same month and no refund button data once fully refunded', function () {
    $this->movements->recordRefund($this->expense, $this->bank, money('100'), '2026-11-25');
    $fresh = $this->movements->recordExpense($this->bank, null, money('5'), '2026-11-26', Nature::Want, 'Chicles');

    $this->get(route('movements.index', ['mes' => '2026-11']))->assertInertia(fn (Assert $page) => $page
        ->has('movements', 3)
        ->where('movements.0.id', $fresh->id)
        ->where('movements.0.refunded_label', null)
        ->where('movements.0.has_refunds', false)
        ->where('movements.0.refund.label', 'Chicles')
        ->where('movements.1.kind', 'refund')
        ->where('movements.1.refund_hint', null)
        ->where('movements.2.id', $this->expense->id)
        ->where('movements.2.refunded_label', 'Reembolsado: 100.00')
        ->where('movements.2.refund', null));
});

it('lists refunds when filtering by their destination account', function () {
    $cash = makeAccount('Caja', AccountType::Cash);
    $refund = $this->movements->recordRefund($this->expense, $cash, money('10'), '2026-12-01');

    $this->get(route('movements.index', ['cuenta' => $cash->id]))->assertInertia(fn (Assert $page) => $page
        ->has('movements', 1)
        ->where('movements.0.id', $refund->id)
        ->where('movements.0.account_label', 'Caja'));
});
