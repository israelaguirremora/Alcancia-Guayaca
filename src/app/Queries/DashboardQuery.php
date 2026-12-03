<?php

namespace App\Queries;

use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\CardBillingService;
use App\Finance\FinanceClock;
use App\Finance\Money;
use App\Finance\Nature;
use App\Finance\Occurrence;
use App\Finance\OccurrenceStatus;
use App\Finance\PaymentKind;
use App\Finance\ScheduledPaymentService;
use App\Finance\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use App\Presenters\ScheduledPaymentPresenter;
use App\Support\SpanishDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Read-only data of the "General" dashboard: the current month and the two
 * previous ones (America/Guayaquil). Every amount goes out as a formatted
 * string; charts also get a plain number used only for their geometry.
 */
class DashboardQuery
{
    private const UNCLASSIFIED = 'unclassified';

    /** Scheduled occurrences shown among the upcoming payments. */
    public const UPCOMING_OCCURRENCES = 6;

    public function __construct(
        private BalanceService $balances,
        private CardBillingService $billing,
        private ScheduledPaymentService $scheduled,
        private ScheduledPaymentPresenter $scheduledPresenter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $today = FinanceClock::today();
        $months = $this->months($today);

        $accounts = Account::query()->active()->orderBy('name')->orderBy('id')->get();
        $balances = $this->balances->balancesCents($accounts);
        $pending = $this->scheduled->pending($today);

        return [
            'months' => array_map(fn (CarbonImmutable $month) => [
                'key' => $month->format('Y-m'),
                'label' => SpanishDate::monthShort($month),
                'long_label' => SpanishDate::month($month),
            ], $months),
            'expenses' => $this->expenses($months),
            'income' => $this->income($months),
            'payments' => $this->payments($accounts, $balances, $today, $pending),
            'alerts' => [
                ...$this->alerts($accounts, $balances, $today),
                ...$this->occurrenceAlerts($pending, $today),
            ],
            'savings' => $this->savings($accounts, $balances),
        ];
    }

    /**
     * @return list<CarbonImmutable> first day of each month, oldest first
     */
    private function months(CarbonImmutable $today): array
    {
        $current = $today->startOfMonth();

        return [$current->subMonthsNoOverflow(2), $current->subMonthNoOverflow(), $current];
    }

    /**
     * Expenses per month stacked by nature. Card purchases count on their
     * purchase date. Transfers and deleted movements are excluded.
     *
     * @param  list<CarbonImmutable>  $months
     * @return array<string, mixed>
     */
    private function expenses(array $months): array
    {
        $rows = $this->monthlySums(TransactionType::Expense, $months, withNature: true);

        $series = [];

        foreach (Nature::cases() as $nature) {
            $series[] = $this->series($nature->value, $nature->label(), $months, $rows, $nature->value);
        }

        // "Sin clasificar" only appears when there are expenses without nature.
        if ($rows->contains(fn ($row) => $row->nature === null)) {
            $series[] = $this->series(self::UNCLASSIFIED, 'Sin clasificar', $months, $rows, null);
        }

        $totals = array_map(
            fn (CarbonImmutable $month) => (int) $rows->where('month', $month->format('Y-m'))->sum('total'),
            $months,
        );

        return [
            'series' => $series,
            'totals' => array_map(fn (int $cents) => $this->point($cents), $totals),
            'has_data' => $rows->isNotEmpty(),
        ];
    }

    /**
     * Total income per month (transfers and deleted movements excluded).
     *
     * @param  list<CarbonImmutable>  $months
     * @return array<string, mixed>
     */
    private function income(array $months): array
    {
        $rows = $this->monthlySums(TransactionType::Income, $months, withNature: false);

        $totals = array_map(
            fn (CarbonImmutable $month) => (int) $rows->where('month', $month->format('Y-m'))->sum('total'),
            $months,
        );

        return [
            'totals' => array_map(fn (int $cents) => $this->point($cents), $totals),
            'has_data' => $rows->isNotEmpty(),
        ];
    }

    /**
     * Next payment due date of every active card, with its current debt
     * (not the statement amount). Cards with debt come first (soonest due
     * date first), then cards without debt ("Sin pago pendiente"), then cards
     * without a billing rule. The UPCOMING_OCCURRENCES nearest occurrences of
     * the scheduled payments pending list are mixed in by due date.
     *
     * @param  Collection<int, Account>  $accounts
     * @param  array<int, int>  $balances
     * @param  list<Occurrence>  $pending
     * @return list<array<string, mixed>>
     */
    private function payments(Collection $accounts, array $balances, CarbonImmutable $today, array $pending): array
    {
        $payments = $accounts
            ->filter(fn (Account $account) => $account->isCreditCard())
            ->map(function (Account $card) use ($balances, $today) {
                $due = $this->billing->nextPaymentDue($card, $today);
                $debt = -$balances[$card->id];
                $days = $due === null ? null : (int) $today->diffInDays($due);

                return [
                    'type' => 'card',
                    'key' => 'card-'.$card->id,
                    'account_id' => $card->id,
                    'name' => $card->name,
                    'has_rule' => $due !== null,
                    'has_debt' => $debt > 0,
                    'due_date' => $due?->toDateString(),
                    'due_label' => $due ? SpanishDate::long($due) : null,
                    'days' => $days,
                    'days_label' => $days === null ? null : $this->daysLabel($days),
                    'debt_label' => $debt < 0 ? 'Saldo a favor' : 'Deuda actual',
                    'debt_formatted' => Money::fromCents(abs($debt))->format(),
                ];
            })
            ->values()
            ->all();

        foreach (array_slice($pending, 0, self::UPCOMING_OCCURRENCES) as $occurrence) {
            $row = $this->scheduledPresenter->pendingRow($occurrence, $today);

            $payments[] = [
                'type' => 'occurrence',
                'key' => 'occurrence-'.$row['key'],
                'name' => $row['name'],
                'has_rule' => true,
                'has_debt' => true,
                'due_date' => $row['due_on'],
                'kind_label' => $row['kind_label'],
                'status' => $row['status'],
                'status_label' => $row['status_label'],
                'date_label' => $row['date_label'],
                'amount_label' => $row['amount_label'],
                'is_income' => $occurrence->template->kind === PaymentKind::Income,
                // Same data the "Pagos programados" page uses to pay it.
                'kind' => $row['kind'],
                'template_id' => $row['template_id'],
                'period' => $row['period'],
                'pay' => $row['pay'],
            ];
        }

        usort($payments, fn (array $a, array $b) => [$a['due_date'] === null, ! $a['has_debt'], $a['due_date'], $a['name']]
            <=> [$b['due_date'] === null, ! $b['has_debt'], $b['due_date'], $b['name']]);

        return $payments;
    }

    /**
     * Only two rules: (a) a card with debt whose next due date is within its
     * alert_days_before (today included); (b) an available non-card account
     * with a negative balance. Archived accounts are excluded.
     *
     * @param  Collection<int, Account>  $accounts
     * @param  array<int, int>  $balances
     * @return list<array<string, string>>
     */
    private function alerts(Collection $accounts, array $balances, CarbonImmutable $today): array
    {
        $alerts = [];

        foreach ($accounts as $account) {
            $balance = $balances[$account->id];

            if ($account->isCreditCard()) {
                $debt = -$balance;
                $due = $debt > 0 ? $this->billing->nextPaymentDue($account, $today) : null;
                $rule = $due ? $this->billing->ruleOn($account, $due) : null;

                if ($due !== null && $rule !== null) {
                    $days = (int) $today->diffInDays($due);

                    if ($days <= $rule->alert_days_before) {
                        $alerts[] = [
                            'key' => 'card-'.$account->id,
                            'level' => 'warning',
                            'title' => "Pago de {$account->name}: ".mb_strtolower($this->daysLabel($days)),
                            'message' => 'Fecha límite '.SpanishDate::long($due).'. Deuda actual '.Money::fromCents($debt)->format().'.',
                        ];
                    }
                }

                continue;
            }

            if ($account->counts_as_available && $balance < 0) {
                $alerts[] = [
                    'key' => 'balance-'.$account->id,
                    'level' => 'danger',
                    'title' => "Saldo negativo en {$account->name}",
                    'message' => 'Saldo '.Money::fromCents($balance)->format().'.',
                ];
            }
        }

        return $alerts;
    }

    /**
     * Rule (c): for an expense or a contribution, an occurrence that is not
     * paid or skipped alerts when its due date is alert_days_before days away
     * or less (today included), and when it is overdue. An income only
     * alerts when unconfirmed (overdue), with no advance notice. Overdue
     * first (oldest first), then by due date: the pending list order.
     *
     * @param  list<Occurrence>  $pending
     * @return list<array<string, string>>
     */
    private function occurrenceAlerts(array $pending, CarbonImmutable $today): array
    {
        $alerts = [];

        foreach ($pending as $occurrence) {
            $template = $occurrence->template;
            $overdue = $occurrence->status === OccurrenceStatus::Overdue;
            $row = $this->scheduledPresenter->pendingRow($occurrence, $today);
            $key = 'occurrence-'.$row['key'];

            if ($template->kind === PaymentKind::Income) {
                if ($overdue) {
                    $period = mb_strtolower($row['period_label']);
                    $alerts[] = [
                        'key' => $key,
                        'level' => 'warning',
                        'title' => "{$template->name} ({$period}): sin confirmar",
                        'message' => "{$row['date_label']}. Monto {$row['amount_label']}. Regístralo en Pagos programados.",
                    ];
                }

                continue;
            }

            $days = (int) $today->diffInDays($occurrence->dueOn);
            $due = SpanishDate::long($occurrence->dueOn);

            if ($overdue) {
                $ago = -$days;
                $alerts[] = [
                    'key' => $key,
                    'level' => 'danger',
                    'title' => "{$template->name}: vencido hace {$ago} ".($ago === 1 ? 'día' : 'días'),
                    'message' => "Fecha límite {$due}. Monto {$row['amount_label']}. Regístralo u omítelo en Pagos programados.",
                ];

                continue;
            }

            if ($days > $template->alert_days_before) {
                continue;
            }

            $alerts[] = [
                'key' => $key,
                'level' => 'warning',
                'title' => $template->name.' '.match ($days) {
                    0 => 'vence hoy',
                    1 => 'vence mañana',
                    default => "vence en {$days} días ({$due})",
                },
                'message' => "Fecha límite {$due}. Monto {$row['amount_label']}.",
            ];
        }

        return $alerts;
    }

    /**
     * Active investment / trust accounts with their computed balance.
     *
     * @param  Collection<int, Account>  $accounts
     * @param  array<int, int>  $balances
     * @return array<string, mixed>
     */
    private function savings(Collection $accounts, array $balances): array
    {
        $investments = $accounts->filter(fn (Account $account) => $account->type === AccountType::Investment);
        $total = $investments->sum(fn (Account $account) => $balances[$account->id]);

        return [
            'accounts' => $investments->map(fn (Account $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'balance_formatted' => Money::fromCents($balances[$account->id])->format(),
            ])->values()->all(),
            'total_formatted' => Money::fromCents((int) $total)->format(),
        ];
    }

    /**
     * @param  list<CarbonImmutable>  $months
     * @return Collection<int, object{month: string, nature: string|null, total: int}>
     */
    private function monthlySums(TransactionType $type, array $months, bool $withNature): Collection
    {
        // Soft-deleted rows are excluded by the SoftDeletes global scope.
        $query = Transaction::query()
            ->where('type', $type->value)
            ->whereBetween('occurred_on', [$months[0]->toDateString(), end($months)->endOfMonth()->toDateString()])
            ->selectRaw("to_char(occurred_on, 'YYYY-MM') AS month, SUM(amount_cents) AS total")
            ->groupByRaw("to_char(occurred_on, 'YYYY-MM')");

        if ($withNature) {
            $query->addSelect('nature')->groupBy('nature');
        }

        return $query->toBase()->get()->map(fn ($row) => (object) [
            'month' => $row->month,
            'nature' => $withNature ? $row->nature : null,
            'total' => (int) $row->total,
        ]);
    }

    /**
     * @param  list<CarbonImmutable>  $months
     * @param  Collection<int, object{month: string, nature: string|null, total: int}>  $rows
     * @return array<string, mixed>
     */
    private function series(string $key, string $label, array $months, Collection $rows, ?string $nature): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'values' => array_map(function (CarbonImmutable $month) use ($rows, $nature) {
                $cents = (int) $rows
                    ->filter(fn ($row) => $row->month === $month->format('Y-m') && $row->nature === $nature)
                    ->sum('total');

                return $this->point($cents);
            }, $months),
        ];
    }

    /**
     * A chart value: a number only for the geometry (dollars) and the server
     * formatted string for every visible text.
     *
     * @return array{value: float, formatted: string}
     */
    private function point(int $cents): array
    {
        return [
            'value' => $cents / 100,
            'formatted' => Money::fromCents($cents)->format(),
        ];
    }

    private function daysLabel(int $days): string
    {
        return match ($days) {
            0 => 'Vence hoy',
            1 => 'Vence mañana',
            default => "Vence en {$days} días",
        };
    }
}
