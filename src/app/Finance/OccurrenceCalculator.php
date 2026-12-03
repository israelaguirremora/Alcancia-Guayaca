<?php

namespace App\Finance;

use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Pure computation of the occurrences of a payment template. It never
 * queries the database: stored rows are passed in, keyed by period
 * (Y-m-d), with their transaction relation loaded (soft deleted included),
 * and "today" is a parameter.
 *
 * - Monthly: every month from starts_on; yearly: the month of starts_on
 *   every year; once: only starts_on.
 * - Due date: due_on_override, or day_to clamped to the last day of the
 *   month. due_from: day_from clamped, never after the due date.
 * - Limited duration: an occurrence is included when its (template) due
 *   date is before starts_on + duration. Archived templates yield nothing.
 * - Amounts: the occurrence's overrides, or the template's.
 */
final class OccurrenceCalculator
{
    /** Safety cap on the number of periods walked for one template. */
    public const MAX_PERIODS = 1200;

    /** Window of the pending list: open occurrences starting within these days. */
    public const UPCOMING_DAYS = 30;

    /**
     * Occurrences whose period is on or before $until, in period order.
     *
     * @param  array<string, PaymentOccurrence>  $rows
     * @return list<Occurrence>
     */
    public function until(PaymentTemplate $template, array $rows, DateTimeInterface $until, DateTimeInterface $today): array
    {
        if ($template->isArchived()) {
            return [];
        }

        $limit = FinanceClock::toDate($until);
        $today = FinanceClock::toDate($today);
        $end = $this->end($template);
        $period = $this->startsOn($template);
        $result = [];

        for ($walked = 0; $walked < self::MAX_PERIODS && $period->lessThanOrEqualTo($limit); $walked++) {
            if ($end !== null && $this->baseDueOn($template, $period)->greaterThanOrEqualTo($end)) {
                break;
            }

            $result[] = $this->build($template, $period, $rows[$period->toDateString()] ?? null, $today);

            $next = $this->next($template, $period);

            if ($next === null) {
                break;
            }

            $period = $next;
        }

        return $result;
    }

    /**
     * The occurrence of $period, or null when the series has no such period.
     *
     * @param  array<string, PaymentOccurrence>  $rows
     */
    public function find(PaymentTemplate $template, array $rows, DateTimeInterface|string $period, DateTimeInterface $today): ?Occurrence
    {
        $period = FinanceClock::toDate($period);

        if ($template->isArchived() || ! $this->inSeries($template, $period)) {
            return null;
        }

        return $this->build($template, $period, $rows[$period->toDateString()] ?? null, FinanceClock::toDate($today));
    }

    /**
     * Whether $period belongs to the series (alignment and duration).
     */
    public function inSeries(PaymentTemplate $template, CarbonImmutable $period): bool
    {
        $start = $this->startsOn($template);

        if ($period->day !== 1 || $period->lessThan($start)) {
            return false;
        }

        $aligned = match ($template->recurrence) {
            Recurrence::Monthly => true,
            Recurrence::Yearly => $period->month === $start->month,
            Recurrence::Once => $period->equalTo($start),
        };

        $end = $this->end($template);

        return $aligned && ($end === null || $this->baseDueOn($template, $period)->lessThan($end));
    }

    /**
     * Build the occurrence of a period from the template and its stored row.
     */
    public function build(PaymentTemplate $template, CarbonImmutable $period, ?PaymentOccurrence $row, CarbonImmutable $today): Occurrence
    {
        $dueOn = $row?->due_on_override !== null
            ? FinanceClock::toDate($row->due_on_override)
            : $this->baseDueOn($template, $period);

        $dueFrom = $this->clampedDay($period, $template->day_from);

        if ($dueFrom->greaterThan($dueOn)) {
            $dueFrom = $dueOn;
        }

        [$min, $max] = $row?->amount_min_cents_override !== null
            ? [$row->amount_min_cents_override, $row->amount_max_cents_override]
            : [$template->amount_min_cents, $template->amount_max_cents];

        return new Occurrence($template, $period, $dueFrom, $dueOn, $min, $max, $this->status($row, $dueOn, $today), $row);
    }

    /**
     * Pending list: every overdue occurrence plus the pending ones whose
     * due_from falls within the next UPCOMING_DAYS days, by due date.
     *
     * @param  iterable<Occurrence>  $occurrences
     * @return list<Occurrence>
     */
    public function pendingList(iterable $occurrences, DateTimeInterface $today): array
    {
        $horizon = FinanceClock::toDate($today)->addDays(self::UPCOMING_DAYS);
        $list = [];

        foreach ($occurrences as $occurrence) {
            if ($occurrence->status === OccurrenceStatus::Overdue
                || ($occurrence->status === OccurrenceStatus::Pending && $occurrence->dueFrom->lessThanOrEqualTo($horizon))) {
                $list[] = $occurrence;
            }
        }

        usort($list, fn (Occurrence $a, Occurrence $b) => [$a->dueOn->timestamp, $a->template->name, $a->template->id]
            <=> [$b->dueOn->timestamp, $b->template->name, $b->template->id]);

        return $list;
    }

    /**
     * Last horizon the pending list needs: today + UPCOMING_DAYS.
     */
    public function horizon(DateTimeInterface $today): CarbonImmutable
    {
        return FinanceClock::toDate($today)->addDays(self::UPCOMING_DAYS);
    }

    /**
     * End of a limited duration (exclusive), or null when permanent.
     */
    public function end(PaymentTemplate $template): ?CarbonImmutable
    {
        if ($template->duration_value === null || $template->duration_unit === null) {
            return null;
        }

        $start = $this->startsOn($template);

        return match ($template->duration_unit) {
            DurationUnit::Days => $start->addDays($template->duration_value),
            DurationUnit::Months => $start->addMonthsNoOverflow($template->duration_value),
            DurationUnit::Years => $start->addYearsNoOverflow($template->duration_value),
        };
    }

    /**
     * Due date from the template alone (day_to clamped to the month).
     */
    public function baseDueOn(PaymentTemplate $template, CarbonImmutable $period): CarbonImmutable
    {
        return $this->clampedDay($period, $template->day_to);
    }

    private function status(?PaymentOccurrence $row, CarbonImmutable $dueOn, CarbonImmutable $today): OccurrenceStatus
    {
        if ($row?->transaction_id !== null && $row->transaction !== null && ! $row->transaction->trashed()) {
            return OccurrenceStatus::Paid;
        }

        if ($row?->skipped_at !== null) {
            return OccurrenceStatus::Skipped;
        }

        return $dueOn->greaterThanOrEqualTo($today) ? OccurrenceStatus::Pending : OccurrenceStatus::Overdue;
    }

    private function next(PaymentTemplate $template, CarbonImmutable $period): ?CarbonImmutable
    {
        return match ($template->recurrence) {
            Recurrence::Monthly => $period->addMonthNoOverflow(),
            Recurrence::Yearly => $period->addYearNoOverflow(),
            Recurrence::Once => null,
        };
    }

    private function startsOn(PaymentTemplate $template): CarbonImmutable
    {
        return FinanceClock::toDate($template->starts_on);
    }

    private function clampedDay(CarbonImmutable $period, int $day): CarbonImmutable
    {
        return $period->setDay(min($day, $period->daysInMonth));
    }
}
