<?php

namespace App\Presenters;

use App\Finance\BalanceService;
use App\Finance\CategoryKind;
use App\Finance\FinanceClock;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\TransactionType;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Support\SpanishDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Read-only props for the movements page and the global "Nuevo movimiento"
 * form. Money and dates leave the server already formatted.
 */
class MovementPresenter
{
    public function __construct(
        private BalanceService $balances,
        private RefundPresenter $refunds,
    ) {}

    /**
     * Movements of one calendar month, optionally filtered by account. A
     * transfer is a single row (its transfer_out row stands for both). A
     * refund is listed in the month it happened, linked to its expense.
     *
     * @return array<string, mixed>
     */
    public function index(?string $month, ?string $accountId): array
    {
        $current = FinanceClock::today()->startOfMonth();
        $selected = $this->resolveMonth($month, $current);

        $accountOptions = Account::query()
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhereHas('transactions'))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $filterAccount = is_numeric($accountId) ? $accountOptions->firstWhere('id', (int) $accountId) : null;

        $query = Transaction::query()
            ->with(['account', 'category.parent', 'refundOf.account', 'refundOf.category.parent', 'fee', 'feeOf'])
            ->withExists('paidOccurrence')
            ->where('type', '!=', TransactionType::TransferIn->value)
            ->whereBetween('occurred_on', [$selected->toDateString(), $selected->endOfMonth()->toDateString()])
            ->orderByDesc('occurred_on')
            ->orderByDesc('id');

        if ($filterAccount !== null) {
            $query->where(fn ($inner) => $inner
                ->where('account_id', $filterAccount->id)
                ->orWhereIn('transfer_id', Transaction::query()
                    ->select('transfer_id')
                    ->whereNotNull('transfer_id')
                    ->where('account_id', $filterAccount->id)));
        }

        /** @var Collection<int, Transaction> $rows */
        $rows = $query->get();

        // Destination rows of the listed transfers, in one query.
        $incoming = Transaction::query()
            ->with('account')
            ->where('type', TransactionType::TransferIn->value)
            ->whereIn('transfer_id', $rows->pluck('transfer_id')->filter()->unique()->values())
            ->get()
            ->keyBy('transfer_id');

        // Refunded totals of the listed expenses and of the refunded ones, in one query.
        $refunded = $this->refunds->refundedByExpense([
            ...$rows->where('type', TransactionType::Expense)->pluck('id'),
            ...$rows->where('type', TransactionType::Refund)->pluck('refund_of_id'),
        ]);

        $previous = $selected->subMonthNoOverflow();
        $next = $selected->addMonthNoOverflow();

        return [
            'month' => [
                'value' => $selected->format('Y-m'),
                'label' => SpanishDate::month($selected),
                'previous' => $previous->format('Y-m'),
                'previous_label' => SpanishDate::month($previous),
                'next' => $next->greaterThan($current) ? null : $next->format('Y-m'),
                'next_label' => $next->greaterThan($current) ? null : SpanishDate::month($next),
            ],
            'filters' => [
                'account_id' => $filterAccount?->id,
            ],
            'accountOptions' => $accountOptions->map(fn (Account $account) => [
                'id' => $account->id,
                'label' => $account->isArchived() ? "{$account->name} (archivada)" : $account->name,
            ])->values()->all(),
            'movements' => $rows
                ->map(fn (Transaction $row) => $this->row($row, $row->transfer_id ? $incoming->get($row->transfer_id) : null, $refunded))
                ->values()
                ->all(),
        ];
    }

    /**
     * Data of the global movement form: active accounts with their computed
     * balance (one aggregate query), active categories as a two-level tree
     * per kind, natures and today's date in America/Guayaquil.
     *
     * @return array<string, mixed>
     */
    public function form(): array
    {
        $accounts = Account::query()->active()->orderBy('name')->orderBy('id')->get();
        $balances = $this->balances->balancesCents($accounts);

        $roots = Category::query()
            ->active()
            ->roots()
            ->with(['children' => fn ($query) => $query->active()->orderBy('name')->orderBy('id')])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $tree = fn (CategoryKind $kind) => $roots
            ->filter(fn (Category $root) => $root->kind === $kind)
            ->map(fn (Category $root) => [
                'id' => $root->id,
                'name' => $root->name,
                'children' => $root->children
                    ->map(fn (Category $child) => ['id' => $child->id, 'name' => $child->name])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        $today = FinanceClock::today();

        return [
            'today' => $today->toDateString(),
            'today_label' => SpanishDate::long($today),
            'accounts' => $accounts->map(fn (Account $account) => [
                ...$this->accountSummary($account),
                'balance_formatted' => $this->balanceLabel($account, $balances[$account->id]),
            ])->values()->all(),
            'categories' => [
                'expense' => $tree(CategoryKind::Expense),
                'income' => $tree(CategoryKind::Income),
            ],
            'natures' => array_map(
                fn (Nature $nature) => ['value' => $nature->value, 'label' => $nature->label()],
                Nature::cases(),
            ),
        ];
    }

    /**
     * @param  Collection<int, int>  $refunded  active refunded total per expense id
     * @return array<string, mixed>
     */
    private function row(Transaction $row, ?Transaction $incoming, Collection $refunded): array
    {
        $kind = match ($row->type) {
            TransactionType::Expense => 'expense',
            TransactionType::Income => 'income',
            TransactionType::Refund => 'refund',
            TransactionType::TransferIn, TransactionType::TransferOut => 'transfer',
        };

        $amount = Money::fromCents($row->amount_cents)->format();
        $category = $row->category;
        $expense = $kind === 'refund' ? $row->refundOf : null;
        $expenseRefunded = $kind === 'expense' ? ($refunded[$row->id] ?? 0) : 0;
        $isFee = $row->isFee();
        $fee = $row->fee;
        $parent = $isFee ? $row->feeOf : null;

        return [
            'id' => $row->id,
            'kind' => $kind,
            'kind_label' => match ($kind) {
                'expense' => 'Gasto',
                'income' => 'Ingreso',
                'refund' => 'Reembolso',
                default => 'Transferencia',
            },
            'date_label' => SpanishDate::short($row->occurred_on),
            'category_label' => match (true) {
                $expense !== null => 'Reembolso de: '.($this->refunds->categoryLabel($expense) ?? $expense->note ?? 'Sin categoría').' · '.SpanishDate::short($expense->occurred_on),
                $category === null => null,
                default => $category->parent ? "{$category->parent->name} › {$category->name}" : $category->name,
            },
            'note' => $row->note,
            'account_label' => $kind === 'transfer'
                ? "{$row->account->name} → ".($incoming?->account->name ?? '—')
                : $row->account->name,
            'nature_label' => $kind === 'expense' ? ($row->nature?->label() ?? 'Sin clasificar') : null,
            'amount_display' => match ($kind) {
                'expense' => "-{$amount}",
                'income', 'refund' => "+{$amount}",
                default => $amount,
            },
            // Refund in another month than its expense: the dashboard lowers the expense's month.
            'refund_hint' => $expense !== null && $expense->occurred_on->format('Y-m') !== $row->occurred_on->format('Y-m')
                ? 'Reduce el gasto de '.SpanishDate::month($expense->occurred_on).'.'
                : null,
            'refunded_label' => $expenseRefunded > 0 ? 'Reembolsado: '.Money::fromCents($expenseRefunded)->format() : null,
            'has_refunds' => $expenseRefunded > 0,
            // A fee row is locked: it is edited or deleted only through its parent.
            'is_fee' => $isFee,
            'fee_of' => $parent === null ? null : [
                'id' => $parent->id,
                'label' => ($parent->isTransfer() ? 'Comisión de la transferencia de ' : 'Comisión del pago de ')
                    .Money::fromCents($parent->amount_cents)->format().' del '.SpanishDate::short($parent->occurred_on),
            ],
            'fee_label' => $fee === null ? null : 'Comisión: '.Money::fromCents($fee->amount_cents)->format(),
            // Transfers always; an expense when it paid an occurrence or already has a fee.
            'fee_editable' => ! $isFee && ($kind === 'transfer'
                || ($kind === 'expense' && ($fee !== null || (bool) $row->getAttribute('paid_occurrence_exists')))),
            // Expense summary for the "Reembolso" tab: for an expense, while
            // something is left to refund; for a refund, its expense without
            // this refund (the most the refund can be edited to).
            'refund' => match (true) {
                $kind === 'expense' && ! $isFee && $row->amount_cents > $expenseRefunded => $this->refunds->expense($row, $expenseRefunded),
                $expense !== null => $this->refunds->expense($expense, ($refunded[$expense->id] ?? 0) - $row->amount_cents),
                default => null,
            },
            'edit' => [
                'type' => $kind,
                // Same single format function, without thousands separators so it can be parsed back.
                'amount' => str_replace(',', '', $amount),
                'occurred_on' => $row->occurred_on->toDateString(),
                'note' => $row->note ?? '',
                'account_id' => $kind === 'transfer' ? null : $row->account_id,
                'from_account_id' => $kind === 'transfer' ? $row->account_id : null,
                'to_account_id' => $kind === 'transfer' ? $incoming?->account_id : null,
                'category_id' => $row->category_id,
                'nature' => $row->nature?->value,
                'fee' => $fee === null ? '' : str_replace(',', '', Money::fromCents($fee->amount_cents)->format()),
            ],
            // Accounts involved, so the form can show archived ones as they are.
            'accounts' => array_values(array_filter([
                $this->accountSummary($row->account),
                $incoming ? $this->accountSummary($incoming->account) : null,
            ])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function accountSummary(Account $account): array
    {
        return [
            'id' => $account->id,
            'name' => $account->name,
            'type_label' => $account->isCreditCard() ? 'Tarjeta' : $account->type->label(),
            'is_credit_card' => $account->isCreditCard(),
            'archived' => $account->isArchived(),
        ];
    }

    private function balanceLabel(Account $account, int $balanceCents): string
    {
        if (! $account->isCreditCard()) {
            return 'Saldo '.Money::fromCents($balanceCents)->format();
        }

        $debt = -$balanceCents;

        return ($debt < 0 ? 'Saldo a favor ' : 'Deuda ').Money::fromCents(abs($debt))->format();
    }

    private function resolveMonth(?string $month, CarbonImmutable $current): CarbonImmutable
    {
        if ($month === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])\z/', $month) !== 1) {
            return $current;
        }

        $parsed = FinanceClock::toDate("{$month}-01");

        // Future months are not allowed: fall back to the current one.
        return $parsed->greaterThan($current) ? $current : $parsed;
    }
}
