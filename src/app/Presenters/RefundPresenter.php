<?php

namespace App\Presenters;

use App\Finance\Money;
use App\Finance\TransactionType;
use App\Models\Transaction;
use App\Support\SpanishDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read-only refund data: the expenses that can still be refunded (search of
 * the "Reembolso" tab) and the expense summary the tab shows. Money and
 * dates leave the server already formatted.
 */
class RefundPresenter
{
    public const MAX_CANDIDATES = 25;

    /**
     * Active expenses of the current owner with something left to refund,
     * newest first. Searches the note, the category (or its parent) and the
     * account name; % and _ in the term are literal. One query for the
     * expenses (refunded totals joined) plus the eager loads.
     *
     * @return list<array<string, mixed>>
     */
    public function candidates(?string $search): array
    {
        $term = trim((string) $search);

        $query = Transaction::query()
            ->ofType(TransactionType::Expense)
            // A transfer fee is never refundable.
            ->whereNull('transactions.fee_of_id')
            ->leftJoinSub($this->refundedTotals(), 'refunded', 'refunded.refund_of_id', '=', 'transactions.id')
            ->whereRaw('transactions.amount_cents - COALESCE(refunded.total, 0) > 0')
            ->select('transactions.*')
            ->selectRaw('COALESCE(refunded.total, 0) AS refunded_cents')
            ->with(['account', 'category.parent'])
            ->orderByDesc('transactions.occurred_on')
            ->orderByDesc('transactions.id')
            ->limit(self::MAX_CANDIDATES);

        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

            $query->where(fn (Builder $inner) => $inner
                ->where('transactions.note', 'ilike', $like)
                ->orWhereHas('account', fn (Builder $account) => $account->where('name', 'ilike', $like))
                ->orWhereHas('category', fn (Builder $category) => $category
                    ->where('name', 'ilike', $like)
                    ->orWhereHas('parent', fn (Builder $parent) => $parent->where('name', 'ilike', $like))));
        }

        return $query->get()
            ->map(fn (Transaction $expense) => $this->expense($expense, (int) $expense->getAttribute('refunded_cents')))
            ->values()
            ->all();
    }

    /**
     * Refunded total of each expense, keyed by expense id (one query).
     *
     * @param  Collection<int, int>|array<int, int>  $expenseIds
     * @return Collection<int, int>
     */
    public function refundedByExpense(Collection|array $expenseIds): Collection
    {
        $ids = collect($expenseIds)->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return $this->refundedTotals()
            ->whereIn('refund_of_id', $ids->all())
            ->pluck('total', 'refund_of_id')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * What the refund tab shows of an expense. $refundedCents is what its
     * active refunds already cover (when editing a refund, without it).
     * "remaining" is the plain amount for the "Reembolso total" field.
     *
     * @return array<string, mixed>
     */
    public function expense(Transaction $expense, int $refundedCents): array
    {
        $remaining = $expense->amount_cents - $refundedCents;
        $category = $this->categoryLabel($expense);
        $remainingFormatted = Money::fromCents($remaining)->format();

        return [
            'id' => $expense->id,
            'occurred_on' => $expense->occurred_on->toDateString(),
            'date_label' => SpanishDate::short($expense->occurred_on),
            'label' => $category ?? $expense->note ?? 'Sin categoría',
            'category_label' => $category ?? 'Sin categoría',
            'nature_label' => $expense->nature?->label() ?? 'Sin clasificar',
            'note' => $expense->note,
            'account_id' => $expense->account_id,
            'account_name' => $expense->account->name,
            'account_archived' => $expense->account->isArchived(),
            'amount_formatted' => Money::fromCents($expense->amount_cents)->format(),
            'remaining_formatted' => $remainingFormatted,
            // Same single format function, without thousands separators so it can be sent back.
            'remaining' => str_replace(',', '', $remainingFormatted),
        ];
    }

    /**
     * "Parent › Child", the category name, or null without category.
     */
    public function categoryLabel(Transaction $expense): ?string
    {
        $category = $expense->category;

        if ($category === null) {
            return null;
        }

        return $category->parent ? "{$category->parent->name} › {$category->name}" : $category->name;
    }

    /**
     * Sum of the active refunds per expense (user scope and soft deletes apply).
     *
     * @return Builder<Transaction>
     */
    private function refundedTotals(): Builder
    {
        return Transaction::query()
            ->ofType(TransactionType::Refund)
            ->selectRaw('refund_of_id, SUM(amount_cents) AS total')
            ->groupBy('refund_of_id');
    }
}
