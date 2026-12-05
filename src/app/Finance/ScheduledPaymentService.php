<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Category;
use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Ownership\Owner;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * All mutations of scheduled payments (templates and their occurrences)
 * and the read models built on OccurrenceCalculator. Movements are created
 * through TransactionService. Every mutation runs in a database transaction.
 *
 * kind, recurrence and starts_on cannot change after creation, and edits
 * only apply forward: past occurrences are frozen first.
 */
class ScheduledPaymentService
{
    public const NAME_MAX_LENGTH = 100;

    public const NOTE_MAX_LENGTH = 500;

    public const DURATION_MAX = 999;

    /** Alert distance (days before the due date) of expenses and contributions. */
    public const ALERT_DAYS_DEFAULT = 3;

    public const ALERT_DAYS_MAX = 30;

    public const FEE_ON_INCOME = 'Un ingreso no lleva comisión de transferencia.';

    /** Months covered by the history: the current one and the two before. */
    public const HISTORY_MONTHS = 3;

    public function __construct(
        private TransactionService $movements,
        private OccurrenceCalculator $calculator,
    ) {}

    public function create(TemplateData $data): PaymentTemplate
    {
        $attributes = $this->validate($data);

        $startsOn = $attributes['starts_on'];

        if ($startsOn->lessThan(FinanceClock::today()->startOfMonth())) {
            throw new FinanceException('El primer mes no puede ser anterior al mes actual.');
        }

        return DB::transaction(fn () => PaymentTemplate::create([
            ...$attributes,
            'user_id' => Owner::requireId(),
            'starts_on' => $startsOn->toDateString(),
        ]));
    }

    /**
     * Update the editable fields (name, duration, amount, days, account,
     * category, nature, alert days, default fee). Past occurrences without a row are frozen first
     * with their previous due date and amounts.
     */
    public function update(PaymentTemplate $template, TemplateData $data): PaymentTemplate
    {
        $this->ensureActive($template);

        $attributes = $this->validate($data);

        if ($attributes['kind'] !== $template->kind
            || $attributes['recurrence'] !== $template->recurrence
            || ! $attributes['starts_on']->equalTo(FinanceClock::toDate($template->starts_on))) {
            throw new FinanceException('El tipo, la frecuencia y el primer mes no se pueden cambiar después de crear la plantilla.');
        }

        unset($attributes['kind'], $attributes['recurrence'], $attributes['starts_on']);

        return DB::transaction(function () use ($template, $attributes) {
            $template = PaymentTemplate::lockForUpdate()->findOrFail($template->id);
            $this->freezePast($template);
            $template->update($attributes);

            return $template;
        });
    }

    /**
     * Stop the series; the history is kept. Archived templates cannot be restored.
     */
    public function archive(PaymentTemplate $template): PaymentTemplate
    {
        if (! $template->isArchived()) {
            DB::transaction(fn () => $template->update(['archived_at' => now()]));
        }

        return $template;
    }

    /**
     * Delete a template that has no history (no payment and no skip). Rows
     * holding only adjustments are deleted with it.
     */
    public function delete(PaymentTemplate $template): void
    {
        DB::transaction(function () use ($template) {
            $hasHistory = $template->occurrences()
                ->where(fn ($query) => $query->whereNotNull('transaction_id')->orWhereNotNull('skipped_at'))
                ->exists();

            if ($hasHistory) {
                throw new FinanceException("La plantilla «{$template->name}» tiene pagos u omisiones registrados: archívala en lugar de borrarla para conservar el historial.");
            }

            $template->occurrences()->delete();
            $template->delete();
        });
    }

    public function skip(PaymentTemplate $template, DateTimeInterface|string $period, ?string $note = null): PaymentOccurrence
    {
        return DB::transaction(function () use ($template, $period, $note) {
            $occurrence = $this->unpaidOccurrence($template, $period, 'omitir');

            if ($occurrence->status === OccurrenceStatus::Skipped) {
                throw new FinanceException('Esa ocurrencia ya está omitida.');
            }

            $row = $this->rowFor($occurrence);
            $row->fill([
                'skipped_at' => now(),
                // A link to a deleted movement is dropped: the occurrence was not paid.
                'transaction_id' => null,
            ]);

            $note = $this->cleanNote($note);

            if ($note !== null) {
                $row->note = $note;
            }

            $row->save();

            return $row;
        });
    }

    public function unskip(PaymentTemplate $template, DateTimeInterface|string $period): PaymentOccurrence
    {
        return DB::transaction(function () use ($template, $period) {
            $occurrence = $this->existingOccurrence($template, $period);

            if ($occurrence->status !== OccurrenceStatus::Skipped || $occurrence->row === null) {
                throw new FinanceException('Esa ocurrencia no está omitida.');
            }

            $occurrence->row->update(['skipped_at' => null]);

            return $occurrence->row;
        });
    }

    /**
     * Change the due date, the amounts and the note of an occurrence that
     * is not paid. A fixed template takes a single amount (no maximum).
     */
    public function adjust(
        PaymentTemplate $template,
        DateTimeInterface|string $period,
        DateTimeInterface|string $dueOn,
        Money $amountMin,
        ?Money $amountMax = null,
        ?string $note = null,
    ): PaymentOccurrence {
        $dueOn = FinanceClock::toDate($dueOn);
        [$min, $max] = $this->validateAmounts($template->isRange() ? AmountMode::Range : AmountMode::Fixed, $amountMin, $amountMax);
        $note = $this->cleanNote($note);

        return DB::transaction(function () use ($template, $period, $dueOn, $min, $max, $note) {
            $occurrence = $this->unpaidOccurrence($template, $period, 'ajustar');

            $row = $this->rowFor($occurrence);
            $row->fill([
                'due_on_override' => $dueOn->toDateString(),
                'amount_min_cents_override' => $min,
                'amount_max_cents_override' => $max,
                'note' => $note,
            ]);
            $row->save();

            return $row;
        });
    }

    /**
     * Record the movement that pays an occurrence and link it. The movement
     * type follows the template kind (expense, income or transfer to an
     * investment account). If TransactionService rejects it, nothing is saved.
     * An optional fee (expenses and contributions) becomes its own expense
     * row; the verdict compares only the movement amount, never the fee.
     */
    public function pay(PaymentTemplate $template, DateTimeInterface|string $period, PaymentInput $input): PaymentResult
    {
        return DB::transaction(function () use ($template, $period, $input) {
            // Serializes payments of the same template (no double payment).
            $template = PaymentTemplate::lockForUpdate()->findOrFail($template->id);
            $occurrence = $this->existingOccurrence($template, $period);

            if ($occurrence->status === OccurrenceStatus::Paid) {
                throw new FinanceException('Esa ocurrencia ya está pagada.');
            }

            if ($occurrence->status === OccurrenceStatus::Skipped) {
                throw new FinanceException('Esa ocurrencia está omitida: reactívala para registrar el pago.');
            }

            // The movement uses only accounts and categories of the template's user.
            foreach ([$input->account, $input->from, $input->to, $input->category] as $model) {
                if ($model !== null && $model->user_id !== $template->user_id) {
                    throw new FinanceException($model instanceof Category ? 'La categoría seleccionada no existe.' : 'La cuenta seleccionada no existe.');
                }
            }

            if ($template->kind === PaymentKind::Income && $input->fee !== null && $input->fee->isPositive()) {
                throw new FinanceException(self::FEE_ON_INCOME);
            }

            $transaction = match ($template->kind) {
                PaymentKind::Expense => $this->movements->recordExpense(
                    $this->required($input->account, 'Elige la cuenta con la que se pagó.'),
                    $input->category, $input->amount, $input->occurredOn, $input->nature, $input->note, $input->fee,
                ),
                PaymentKind::Income => $this->movements->recordIncome(
                    $this->required($input->account, 'Elige la cuenta en la que se depositó.'),
                    $input->category, $input->amount, $input->occurredOn, $input->note,
                ),
                PaymentKind::Contribution => $this->movements->recordTransfer(
                    $this->required($input->from, 'Elige la cuenta de origen del aporte.'),
                    $this->investmentAccount($this->required($input->to, 'Elige la cuenta de inversión de destino.')),
                    $input->amount, $input->occurredOn, $input->note, $input->fee,
                )->out,
            };

            $row = $this->rowFor($occurrence);
            $row->transaction_id = $transaction->id;
            $row->save();
            $row->setRelation('transaction', $transaction);

            return new PaymentResult(
                $row,
                $transaction,
                Verdict::for($template->kind, $transaction->amount_cents, $occurrence->amountMinCents, $occurrence->amountMaxCents),
            );
        });
    }

    /**
     * Pending list (OccurrenceCalculator::pendingList) of all active templates.
     *
     * @return list<Occurrence>
     */
    public function pending(?DateTimeInterface $today = null): array
    {
        $today = $today === null ? FinanceClock::today() : FinanceClock::toDate($today);
        $horizon = $this->calculator->horizon($today);
        $occurrences = [];

        foreach ($this->activeTemplates() as $template) {
            array_push($occurrences, ...$this->calculator->until($template, $this->rowsOf($template), $horizon, $today));
        }

        return $this->calculator->pendingList($occurrences, $today);
    }

    /**
     * Paid and skipped occurrences of the last HISTORY_MONTHS months
     * (archived templates included), newest period first.
     *
     * @return list<Occurrence>
     */
    public function history(?DateTimeInterface $today = null): array
    {
        $today = $today === null ? FinanceClock::today() : FinanceClock::toDate($today);
        $from = $today->startOfMonth()->subMonthsNoOverflow(self::HISTORY_MONTHS - 1);

        $rows = PaymentOccurrence::query()
            ->with(['template', 'transaction'])
            ->whereDate('period', '>=', $from->toDateString())
            ->where(fn ($query) => $query->whereNotNull('transaction_id')->orWhereNotNull('skipped_at'))
            ->get();

        $history = [];

        foreach ($rows as $row) {
            $occurrence = $this->calculator->build($row->template, FinanceClock::toDate($row->period), $row, $today);

            if ($occurrence->status === OccurrenceStatus::Paid || $occurrence->status === OccurrenceStatus::Skipped) {
                $history[] = $occurrence;
            }
        }

        usort($history, fn (Occurrence $a, Occurrence $b) => [$b->period->timestamp, $b->dueOn->timestamp, $a->template->name]
            <=> [$a->period->timestamp, $a->dueOn->timestamp, $b->template->name]);

        return $history;
    }

    /**
     * Verdict of a paid occurrence against the current amount of its movement.
     */
    public function verdict(Occurrence $occurrence): ?Verdict
    {
        $transaction = $occurrence->transaction();

        return $transaction === null
            ? null
            : Verdict::for($occurrence->template->kind, $transaction->amount_cents, $occurrence->amountMinCents, $occurrence->amountMaxCents);
    }

    /**
     * Occurrences of one template up to $until (for summaries and tests).
     *
     * @return list<Occurrence>
     */
    public function occurrencesUntil(PaymentTemplate $template, DateTimeInterface $until, ?DateTimeInterface $today = null): array
    {
        $today = $today === null ? FinanceClock::today() : FinanceClock::toDate($today);

        return $this->calculator->until($template, $this->rowsOf($template), $until, $today);
    }

    /**
     * The occurrence of a period, or null when the series has no such period.
     */
    public function occurrence(PaymentTemplate $template, DateTimeInterface|string $period, ?DateTimeInterface $today = null): ?Occurrence
    {
        $today = $today === null ? FinanceClock::today() : FinanceClock::toDate($today);

        return $this->calculator->find($template, $this->rowsOf($template), $this->parsePeriod($period), $today);
    }

    /**
     * Stored rows of a template keyed by period, with their movement
     * (soft deleted included).
     *
     * @return array<string, PaymentOccurrence>
     */
    public function rowsOf(PaymentTemplate $template): array
    {
        $rows = [];

        foreach ($template->occurrences()->with('transaction')->get() as $row) {
            $rows[FinanceClock::toDate($row->period)->toDateString()] = $row;
        }

        return $rows;
    }

    /**
     * @return iterable<PaymentTemplate>
     */
    private function activeTemplates(): iterable
    {
        return PaymentTemplate::query()->active()->with(['account', 'category'])->orderBy('name')->orderBy('id')->get();
    }

    /**
     * Before an edit: give every occurrence of a month before the current
     * one that has no row a row holding its current due date and amounts.
     */
    private function freezePast(PaymentTemplate $template): void
    {
        $today = FinanceClock::today();
        $lastPast = $today->startOfMonth()->subDay();

        foreach ($this->calculator->until($template, $this->rowsOf($template), $lastPast, $today) as $occurrence) {
            if ($occurrence->row !== null) {
                continue;
            }

            PaymentOccurrence::create([
                'user_id' => $template->user_id,
                'payment_template_id' => $template->id,
                'period' => $occurrence->period->toDateString(),
                'due_on_override' => $occurrence->dueOn->toDateString(),
                'amount_min_cents_override' => $occurrence->amountMinCents,
                'amount_max_cents_override' => $occurrence->amountMaxCents,
            ]);
        }
    }

    private function existingOccurrence(PaymentTemplate $template, DateTimeInterface|string $period): Occurrence
    {
        $occurrence = $this->occurrence($template, $period);

        if ($occurrence === null) {
            throw new FinanceException("La plantilla «{$template->name}» no tiene una ocurrencia en ese mes.");
        }

        return $occurrence;
    }

    /**
     * An occurrence of the series that is not paid.
     */
    private function unpaidOccurrence(PaymentTemplate $template, DateTimeInterface|string $period, string $action): Occurrence
    {
        $occurrence = $this->existingOccurrence($template, $period);

        if ($occurrence->status === OccurrenceStatus::Paid) {
            throw new FinanceException("Esa ocurrencia ya está pagada y no se puede {$action}.");
        }

        return $occurrence;
    }

    private function rowFor(Occurrence $occurrence): PaymentOccurrence
    {
        return $occurrence->row ?? new PaymentOccurrence([
            'user_id' => $occurrence->template->user_id,
            'payment_template_id' => $occurrence->template->id,
            'period' => $occurrence->period->toDateString(),
        ]);
    }

    private function parsePeriod(DateTimeInterface|string $period): CarbonImmutable
    {
        $date = FinanceClock::toDate($period);

        if ($date->day !== 1) {
            throw new FinanceException('El mes de la ocurrencia debe indicarse como el día 1 del mes.');
        }

        return $date;
    }

    /**
     * Validate a template input and return its attributes (kind, recurrence
     * and starts_on included).
     *
     * @return array<string, mixed>
     */
    private function validate(TemplateData $data): array
    {
        $name = trim($data->name);

        if ($name === '') {
            throw new FinanceException('El nombre de la plantilla es obligatorio.');
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw new FinanceException('El nombre de la plantilla no puede superar '.self::NAME_MAX_LENGTH.' caracteres.');
        }

        $kind = PaymentKind::tryFrom($data->kind)
            ?? throw new FinanceException('El tipo debe ser gasto, ingreso o aporte.');

        $recurrence = Recurrence::tryFrom($data->recurrence)
            ?? throw new FinanceException('La frecuencia debe ser mensual, anual o pago único.');

        $startsOn = FinanceClock::toDate($data->startsOn);

        if ($startsOn->day !== 1) {
            throw new FinanceException('El primer mes debe indicarse como el día 1 del mes.');
        }

        [$durationValue, $durationUnit] = $this->validateDuration($recurrence, $data->durationValue, $data->durationUnit);
        $this->validateDays($kind, $data->dayFrom, $data->dayTo);

        $mode = AmountMode::tryFrom($data->amountMode)
            ?? throw new FinanceException('El monto debe ser fijo o variable.');

        [$min, $max] = $this->validateAmounts($mode, $data->amountMin, $data->amountMax);

        $this->validateAccount($kind, $data->account);
        $this->validateCategory($kind, $data->category);
        $nature = $this->validateNature($kind, $data->nature);
        $alertDays = $this->validateAlertDays($kind, $data->alertDaysBefore);
        $fee = $this->validateFee($kind, $data->feeAmount);

        return [
            'name' => $name,
            'kind' => $kind,
            'recurrence' => $recurrence,
            'starts_on' => $startsOn,
            'day_from' => $data->dayFrom,
            'day_to' => $data->dayTo,
            'duration_value' => $durationValue,
            'duration_unit' => $durationUnit,
            'amount_mode' => $mode,
            'amount_min_cents' => $min,
            'amount_max_cents' => $max,
            'account_id' => $data->account?->id,
            'category_id' => $data->category?->id,
            'nature' => $nature,
            'alert_days_before' => $alertDays,
            'fee_amount_cents' => $fee,
        ];
    }

    /**
     * Default transfer fee in cents: null when empty or zero. Incomes have none.
     */
    private function validateFee(PaymentKind $kind, ?Money $fee): ?int
    {
        if ($fee === null || ! $fee->isPositive()) {
            return null;
        }

        if ($kind === PaymentKind::Income) {
            throw new FinanceException(self::FEE_ON_INCOME);
        }

        return $fee->cents;
    }

    /**
     * Incomes have no advance alert: the value is ignored and the default kept.
     */
    private function validateAlertDays(PaymentKind $kind, int $days): int
    {
        if ($kind === PaymentKind::Income) {
            return self::ALERT_DAYS_DEFAULT;
        }

        if ($days < 0 || $days > self::ALERT_DAYS_MAX) {
            throw new FinanceException('Los días de aviso deben estar entre 0 y '.self::ALERT_DAYS_MAX.'.');
        }

        return $days;
    }

    /**
     * @return array{0: int|null, 1: DurationUnit|null}
     */
    private function validateDuration(Recurrence $recurrence, ?int $value, ?string $unit): array
    {
        if ($value === null && $unit === null) {
            return [null, null];
        }

        if ($recurrence === Recurrence::Once) {
            throw new FinanceException('Un pago único no lleva duración.');
        }

        if ($value === null || $unit === null) {
            throw new FinanceException('Indica la cantidad y la unidad de la duración, o elige «Permanente».');
        }

        if ($value < 1 || $value > self::DURATION_MAX) {
            throw new FinanceException('La duración debe ser un número entre 1 y '.self::DURATION_MAX.'.');
        }

        $parsed = DurationUnit::tryFrom($unit)
            ?? throw new FinanceException('La unidad de la duración debe ser días, meses o años.');

        return [$value, $parsed];
    }

    private function validateDays(PaymentKind $kind, int $from, int $to): void
    {
        if ($from < 1 || $from > 31 || $to < 1 || $to > 31) {
            throw new FinanceException('Los días deben estar entre 1 y 31.');
        }

        if ($kind !== PaymentKind::Income && $from !== $to) {
            throw new FinanceException('Un gasto o un aporte tiene una sola fecha límite: el día inicial y el final deben ser iguales.');
        }

        if ($from > $to) {
            throw new FinanceException('El primer día de la ventana no puede ser posterior al último.');
        }
    }

    /**
     * @return array{0: int, 1: int|null} minimum (or fixed amount) and maximum in cents
     */
    private function validateAmounts(AmountMode $mode, Money $min, ?Money $max): array
    {
        if ($mode === AmountMode::Fixed) {
            if (! $min->isPositive()) {
                throw new FinanceException('El monto debe ser mayor que cero.');
            }

            if ($max !== null) {
                throw new FinanceException('Un monto fijo no lleva máximo.');
            }

            return [$min->cents, null];
        }

        if (! $min->isPositive()) {
            throw new FinanceException('El monto mínimo debe ser mayor que cero.');
        }

        if ($max === null || $max->cents <= $min->cents) {
            throw new FinanceException('El monto máximo debe ser mayor que el mínimo.');
        }

        return [$min->cents, $max->cents];
    }

    private function validateAccount(PaymentKind $kind, ?Account $account): void
    {
        if ($account !== null && $account->user_id !== Owner::requireId()) {
            throw new FinanceException('La cuenta seleccionada no existe.');
        }

        if ($account === null) {
            if ($kind === PaymentKind::Contribution) {
                throw new FinanceException('Un aporte requiere la cuenta de inversión de destino.');
            }

            return;
        }

        if ($account->isArchived()) {
            throw new FinanceException("La cuenta «{$account->name}» está archivada.");
        }

        if ($kind === PaymentKind::Contribution) {
            $this->investmentAccount($account);
        }

        if ($kind === PaymentKind::Income && $account->isCreditCard()) {
            throw new FinanceException('Un ingreso se deposita en una cuenta, no en una tarjeta de crédito.');
        }
    }

    private function validateCategory(PaymentKind $kind, ?Category $category): void
    {
        if ($category === null) {
            return;
        }

        if ($category->user_id !== Owner::requireId()) {
            throw new FinanceException('La categoría seleccionada no existe.');
        }

        $expected = $kind->categoryKind();

        if ($expected === null) {
            throw new FinanceException('Un aporte no lleva categoría.');
        }

        if ($category->isArchived()) {
            throw new FinanceException("La categoría «{$category->name}» está archivada.");
        }

        if ($category->kind !== $expected) {
            throw new FinanceException("La categoría «{$category->name}» es de tipo {$category->kind->label()} y no corresponde a una plantilla de tipo {$kind->label()}.");
        }
    }

    private function validateNature(PaymentKind $kind, ?string $nature): ?Nature
    {
        if ($nature === null || $nature === '') {
            return null;
        }

        if ($kind !== PaymentKind::Expense) {
            throw new FinanceException('La naturaleza (necesario, gusto, imprevisto) solo aplica a gastos.');
        }

        return Nature::tryFrom($nature)
            ?? throw new FinanceException('La naturaleza debe ser necesario, gusto o imprevisto.');
    }

    private function investmentAccount(Account $account): Account
    {
        if ($account->type !== AccountType::Investment) {
            throw new FinanceException("La cuenta «{$account->name}» no es de tipo Inversión: un aporte va a una cuenta de inversión.");
        }

        return $account;
    }

    private function ensureActive(PaymentTemplate $template): void
    {
        if ($template->isArchived()) {
            throw new FinanceException("La plantilla «{$template->name}» está archivada y no se puede modificar.");
        }
    }

    /**
     * @template T
     *
     * @param  T|null  $value
     * @return T
     */
    private function required(mixed $value, string $message): mixed
    {
        if ($value === null) {
            throw new FinanceException($message);
        }

        return $value;
    }

    private function cleanNote(?string $note): ?string
    {
        $note = $note === null ? null : trim($note);

        if ($note === null || $note === '') {
            return null;
        }

        if (mb_strlen($note) > self::NOTE_MAX_LENGTH) {
            throw new FinanceException('La nota no puede superar '.self::NOTE_MAX_LENGTH.' caracteres.');
        }

        return $note;
    }
}
