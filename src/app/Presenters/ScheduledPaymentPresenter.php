<?php

namespace App\Presenters;

use App\Finance\AccountType;
use App\Finance\BalanceService;
use App\Finance\DurationUnit;
use App\Finance\FinanceClock;
use App\Finance\Money;
use App\Finance\Occurrence;
use App\Finance\OccurrenceCalculator;
use App\Finance\OccurrenceStatus;
use App\Finance\PaymentKind;
use App\Finance\Recurrence;
use App\Finance\ScheduledPaymentService;
use App\Models\Account;
use App\Models\PaymentTemplate;
use App\Support\SpanishDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Data of the "Pagos programados" page and of the pending payments shown
 * on the dashboard. Money and dates are formatted here; the frontend never
 * formats or parses money.
 */
class ScheduledPaymentPresenter
{
    /** @var list<int>|null */
    private ?array $investmentIds = null;

    public function __construct(
        private ScheduledPaymentService $scheduled,
        private OccurrenceCalculator $calculator,
        private BalanceService $balances,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function index(): array
    {
        $today = FinanceClock::today();
        $templates = PaymentTemplate::query()->with(['account', 'category'])->orderBy('name')->orderBy('id')->get();
        $withHistory = PaymentTemplate::query()
            ->whereHas('occurrences', fn ($query) => $query->whereNotNull('transaction_id')->orWhereNotNull('skipped_at'))
            ->pluck('id')
            ->flip();

        $investment = Account::query()->active()->where('type', AccountType::Investment->value)->orderBy('name')->get();
        $balances = $this->balances->balancesCents($investment->all());

        return [
            'pending' => array_map(fn (Occurrence $occurrence) => $this->pendingRow($occurrence, $today), $this->scheduled->pending($today)),
            'templates' => [
                'active' => $templates->reject->isArchived()
                    ->map(fn (PaymentTemplate $template) => $this->templateRow($template, $today, ! $withHistory->has($template->id)))
                    ->values(),
                'archived' => $templates->filter->isArchived()
                    ->map(fn (PaymentTemplate $template) => $this->templateRow($template, $today, false))
                    ->values(),
            ],
            'history' => array_map(fn (Occurrence $occurrence) => $this->historyRow($occurrence), $this->scheduled->history($today)),
            'options' => [
                'current_month' => $today->format('Y-m'),
                'current_month_label' => SpanishDate::month($today),
                'investment_accounts' => $investment->map(fn (Account $account) => [
                    'id' => $account->id,
                    'name' => $account->name,
                    'type_label' => $account->type->label(),
                    'is_credit_card' => false,
                    'archived' => false,
                    'balance_formatted' => Money::fromCents($balances[$account->id])->format(),
                ])->values(),
            ],
        ];
    }

    /**
     * The $limit nearest occurrences of the pending list (dashboard).
     *
     * @return list<array<string, mixed>>
     */
    public function upcoming(CarbonImmutable $today, int $limit): array
    {
        return array_map(
            fn (Occurrence $occurrence) => $this->pendingRow($occurrence, $today),
            array_slice($this->scheduled->pending($today), 0, $limit),
        );
    }

    /**
     * Overdue occurrences (oldest first), for the dashboard alerts.
     *
     * @return list<array<string, mixed>>
     */
    public function overdue(CarbonImmutable $today): array
    {
        $overdue = array_values(array_filter(
            $this->scheduled->pending($today),
            fn (Occurrence $occurrence) => $occurrence->status === OccurrenceStatus::Overdue,
        ));

        return array_map(fn (Occurrence $occurrence) => $this->pendingRow($occurrence, $today), $overdue);
    }

    /**
     * @return array<string, mixed>
     */
    public function pendingRow(Occurrence $occurrence, CarbonImmutable $today): array
    {
        $template = $occurrence->template;

        return [
            'key' => $template->id.'-'.$occurrence->period->format('Y-m'),
            'template_id' => $template->id,
            'period' => $occurrence->period->format('Y-m'),
            'period_label' => SpanishDate::month($occurrence->period),
            'name' => $template->name,
            'kind' => $template->kind->value,
            'kind_label' => $template->kind->label(),
            'status' => $occurrence->status->value,
            'status_label' => $occurrence->status->label($template->kind),
            'date_label' => $this->dateLabel($occurrence, $today),
            'due_on' => $occurrence->dueOn->toDateString(),
            'days_overdue' => $occurrence->status === OccurrenceStatus::Overdue ? (int) $occurrence->dueOn->diffInDays($today) : 0,
            'amount_label' => $this->amountLabel($occurrence->amountMinCents, $occurrence->amountMaxCents),
            'note' => $occurrence->row?->note,
            'pay' => $this->payValues($occurrence, $today),
            'adjust' => [
                'due_on' => $occurrence->dueOn->toDateString(),
                'amount_min' => $this->plain($occurrence->amountMinCents),
                'amount_max' => $occurrence->amountMaxCents === null ? '' : $this->plain($occurrence->amountMaxCents),
                'note' => $occurrence->row?->note ?? '',
                'is_range' => $template->isRange(),
            ],
        ];
    }

    /**
     * Text of the due date or window, by kind and status.
     */
    private function dateLabel(Occurrence $occurrence, CarbonImmutable $today): string
    {
        $kind = $occurrence->template->kind;
        $overdue = $occurrence->status === OccurrenceStatus::Overdue;

        if ($kind === PaymentKind::Income) {
            $window = $occurrence->hasWindow()
                ? 'entre el '.$occurrence->dueFrom->day.' y el '.$this->dayMonth($occurrence->dueOn, $today)
                : 'el '.$this->dayMonth($occurrence->dueOn, $today);

            return ($overdue ? 'Se esperaba ' : 'Se espera ').$window;
        }

        if ($overdue) {
            $days = (int) $occurrence->dueOn->diffInDays($today);

            return 'Vencido hace '.$days.' '.($days === 1 ? 'día' : 'días').' (el '.$this->dayMonth($occurrence->dueOn, $today).')';
        }

        if ($occurrence->dueOn->equalTo($today)) {
            return 'Vence hoy';
        }

        return 'Vence el '.$this->dayMonth($occurrence->dueOn, $today);
    }

    /**
     * Prefilled values of the movement modal in "pay an occurrence" mode.
     *
     * @return array<string, mixed>
     */
    private function payValues(Occurrence $occurrence, CarbonImmutable $today): array
    {
        $template = $occurrence->template;
        $account = $template->account !== null && ! $template->account->isArchived() ? $template->account : null;
        $category = $template->category !== null && ! $template->category->isArchived() ? $template->category : null;
        $fixed = $occurrence->amountMaxCents === null;

        $type = match ($template->kind) {
            PaymentKind::Expense => 'expense',
            PaymentKind::Income => 'income',
            PaymentKind::Contribution => 'transfer',
        };

        return [
            'title' => match ($template->kind) {
                PaymentKind::Expense => 'Registrar pago',
                PaymentKind::Income => 'Registrar ingreso',
                PaymentKind::Contribution => 'Registrar aporte',
            }.": {$template->name}",
            // Fixed amount: the modal locks the amount until "Pagué otro monto".
            'is_fixed' => $fixed,
            // A contribution only goes to an active investment account.
            'to_account_ids' => $type === 'transfer' ? $this->investmentAccountIds() : null,
            'amount_hint' => $fixed
                ? 'Monto esperado: '.Money::fromCents($occurrence->amountMinCents)->format().'.'
                : 'Monto esperado: entre '.Money::fromCents($occurrence->amountMinCents)->format().' y '.Money::fromCents($occurrence->amountMaxCents)->format().'.',
            'values' => [
                'type' => $type,
                'amount' => $fixed ? $this->plain($occurrence->amountMinCents) : '',
                'occurred_on' => $today->toDateString(),
                'note' => '',
                'account_id' => $type === 'transfer' || ($type === 'income' && $account?->isCreditCard()) ? null : $account?->id,
                'from_account_id' => null,
                'to_account_id' => $type === 'transfer' ? $account?->id : null,
                'category_id' => $type === 'transfer' ? null : $category?->id,
                'nature' => $type === 'expense' ? $template->nature?->value : null,
                // The template's default fee; editable on each payment.
                'fee' => $type !== 'income' && $template->fee_amount_cents !== null ? $this->plain($template->fee_amount_cents) : '',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function templateRow(PaymentTemplate $template, CarbonImmutable $today, bool $canDelete): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'kind' => $template->kind->value,
            'kind_label' => $template->kind->label(),
            'recurrence_label' => $template->recurrence->label(),
            'summary' => $this->summary($template, $today),
            'day_label' => $template->kind === PaymentKind::Income
                ? ($template->day_from === $template->day_to ? "Se espera el día {$template->day_to}" : "Se espera entre el día {$template->day_from} y el día {$template->day_to}")
                : "Fecha límite: día {$template->day_to}",
            'amount_label' => $this->amountLabel($template->amount_min_cents, $template->amount_max_cents),
            'account_label' => $template->account?->name,
            'category_label' => $template->category?->name,
            'archived' => $template->isArchived(),
            'archived_label' => $template->archived_at === null ? null : 'Archivada el '.SpanishDate::short($template->archived_at),
            'can_delete' => $canDelete,
            'values' => [
                'name' => $template->name,
                'kind' => $template->kind->value,
                'recurrence' => $template->recurrence->value,
                'starts_month' => $template->starts_on->format('Y-m'),
                'duration_mode' => $template->duration_value === null ? 'permanent' : 'limited',
                'duration_value' => $template->duration_value === null ? '' : (string) $template->duration_value,
                'duration_unit' => $template->duration_unit?->value ?? DurationUnit::Months->value,
                'amount_mode' => $template->amount_mode->value,
                'amount_min' => $this->plain($template->amount_min_cents),
                'amount_max' => $template->amount_max_cents === null ? '' : $this->plain($template->amount_max_cents),
                'day_from' => (string) $template->day_from,
                'day_to' => (string) $template->day_to,
                'account_id' => $template->account_id,
                'category_id' => $template->category_id,
                'nature' => $template->nature?->value,
                'alert_days_before' => (string) $template->alert_days_before,
                'fee_amount' => $template->fee_amount_cents === null ? '' : $this->plain($template->fee_amount_cents),
            ],
        ];
    }

    /**
     * "Cada mes · permanente", "Cada mes · 3 pagos restantes, último el …",
     * "Pago único · 15 de enero de 2027".
     */
    private function summary(PaymentTemplate $template, CarbonImmutable $today): string
    {
        $calculator = $this->calculator;
        $prefix = match ($template->recurrence) {
            Recurrence::Monthly => 'Cada mes',
            Recurrence::Yearly => 'Cada año',
            Recurrence::Once => 'Pago único',
        };

        $active = $template->replicate(['archived_at']);
        $active->id = $template->id;
        $rows = $this->scheduled->rowsOf($template);

        if ($template->recurrence === Recurrence::Once) {
            $single = $calculator->find($active, $rows, FinanceClock::toDate($template->starts_on), $today);

            return $prefix.' · '.SpanishDate::long($single?->dueOn ?? FinanceClock::toDate($template->starts_on));
        }

        $end = $calculator->end($template);

        if ($end === null) {
            return $prefix.' · permanente';
        }

        $occurrences = $calculator->until($active, $rows, $end, $today);
        $last = end($occurrences);
        $open = count(array_filter($occurrences, fn (Occurrence $occurrence) => $occurrence->isOpen()));
        $noun = match ($template->kind) {
            PaymentKind::Expense => ['pago', 'pagos'],
            PaymentKind::Income => ['ingreso', 'ingresos'],
            PaymentKind::Contribution => ['aporte', 'aportes'],
        };

        if ($last === false) {
            return $prefix.' · sin '.$noun[1];
        }

        $lastLabel = 'último el '.SpanishDate::long($last->dueOn);

        if ($open === 0) {
            return $prefix.' · terminado, '.$lastLabel;
        }

        return $prefix.' · '.$open.' '.($open === 1 ? $noun[0].' restante' : $noun[1].' restantes').', '.$lastLabel;
    }

    /**
     * @return array<string, mixed>
     */
    private function historyRow(Occurrence $occurrence): array
    {
        $template = $occurrence->template;
        $transaction = $occurrence->transaction();
        $verdict = $this->scheduled->verdict($occurrence);

        return [
            'key' => $template->id.'-'.$occurrence->period->format('Y-m'),
            'template_id' => $template->id,
            'period' => $occurrence->period->format('Y-m'),
            'period_label' => SpanishDate::month($occurrence->period),
            'name' => $template->name,
            'kind' => $template->kind->value,
            'kind_label' => $template->kind->label(),
            'status' => $occurrence->status->value,
            'status_label' => $occurrence->status->label($template->kind),
            'date_label' => $transaction !== null
                ? SpanishDate::short($transaction->occurred_on)
                : 'Omitido el '.SpanishDate::short(FinanceClock::toDate($occurrence->row->skipped_at->setTimezone(FinanceClock::TIMEZONE))),
            'amount_label' => $transaction !== null
                ? Money::fromCents($transaction->amount_cents)->format()
                : $this->amountLabel($occurrence->amountMinCents, $occurrence->amountMaxCents),
            'verdict' => $verdict?->message,
            'verdict_outcome' => $verdict?->outcome,
            'note' => $occurrence->row?->note,
            'can_unskip' => $occurrence->status === OccurrenceStatus::Skipped && ! $template->isArchived(),
        ];
    }

    /**
     * Ids of the active investment accounts (computed once per request).
     *
     * @return list<int>
     */
    private function investmentAccountIds(): array
    {
        return $this->investmentIds ??= Account::query()->active()
            ->where('type', AccountType::Investment->value)
            ->orderBy('name')
            ->pluck('id')
            ->all();
    }

    private function amountLabel(int $minCents, ?int $maxCents): string
    {
        return $maxCents === null
            ? Money::fromCents($minCents)->format()
            : Money::fromCents($minCents)->format().'–'.Money::fromCents($maxCents)->format();
    }

    /**
     * Amount for an input: the single format function without thousands
     * separators, so the server can parse it back.
     */
    private function plain(int $cents): string
    {
        return str_replace(',', '', Money::fromCents($cents)->format());
    }

    /**
     * "15 de diciembre", with the year when it is not the current one.
     */
    private function dayMonth(CarbonInterface $date, CarbonImmutable $today): string
    {
        return $date->year === $today->year
            ? $date->locale('es')->isoFormat('D [de] MMMM')
            : SpanishDate::long($date);
    }
}
