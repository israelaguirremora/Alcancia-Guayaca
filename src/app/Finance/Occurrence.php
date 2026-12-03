<?php

namespace App\Finance;

use App\Models\PaymentOccurrence;
use App\Models\PaymentTemplate;
use App\Models\Transaction;
use Carbon\CarbonImmutable;

/**
 * A payment template in one period (first day of a month), computed by
 * OccurrenceCalculator. Never stored as such: $row is the stored action
 * (payment, skip or adjustment), if any.
 */
final class Occurrence
{
    public function __construct(
        public readonly PaymentTemplate $template,
        public readonly CarbonImmutable $period,
        public readonly CarbonImmutable $dueFrom,
        public readonly CarbonImmutable $dueOn,
        public readonly int $amountMinCents,
        public readonly ?int $amountMaxCents,
        public readonly OccurrenceStatus $status,
        public readonly ?PaymentOccurrence $row,
    ) {}

    public function isOpen(): bool
    {
        return $this->status === OccurrenceStatus::Pending || $this->status === OccurrenceStatus::Overdue;
    }

    /**
     * The movement that paid it (never a soft deleted one).
     */
    public function transaction(): ?Transaction
    {
        return $this->status === OccurrenceStatus::Paid ? $this->row?->transaction : null;
    }

    /**
     * Whether the window spans several days (incomes); otherwise it is a single due date.
     */
    public function hasWindow(): bool
    {
        return ! $this->dueFrom->equalTo($this->dueOn);
    }
}
