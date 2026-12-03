<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Category;
use DateTimeInterface;

/**
 * The movement that pays an occurrence (same data as the movement form).
 * Expenses and incomes use $account; contributions use $from and $to.
 */
final class PaymentInput
{
    public function __construct(
        public readonly Money $amount,
        public readonly DateTimeInterface|string $occurredOn,
        public readonly ?Account $account = null,
        public readonly ?Category $category = null,
        public readonly ?Nature $nature = null,
        public readonly ?Account $from = null,
        public readonly ?Account $to = null,
        public readonly ?string $note = null,
    ) {}
}
