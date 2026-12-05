<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Category;

/**
 * Input of a payment template, as typed by the user. ScheduledPaymentService
 * validates every field (kind, recurrence, unit, mode and nature are raw strings).
 */
final class TemplateData
{
    public function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly string $recurrence,
        public readonly string $startsOn,
        public readonly int $dayFrom,
        public readonly int $dayTo,
        public readonly ?int $durationValue,
        public readonly ?string $durationUnit,
        public readonly string $amountMode,
        public readonly Money $amountMin,
        public readonly ?Money $amountMax,
        public readonly ?Account $account = null,
        public readonly ?Category $category = null,
        public readonly ?string $nature = null,
        public readonly int $alertDaysBefore = ScheduledPaymentService::ALERT_DAYS_DEFAULT,
        public readonly ?Money $feeAmount = null,
    ) {}
}
