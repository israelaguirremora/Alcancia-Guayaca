<?php

namespace App\Finance;

use App\Models\PaymentOccurrence;
use App\Models\Transaction;

/**
 * Result of paying an occurrence: the stored row, the linked movement (the
 * transfer_out row for a contribution) and the verdict on the amount.
 */
final class PaymentResult
{
    public function __construct(
        public readonly PaymentOccurrence $row,
        public readonly Transaction $transaction,
        public readonly Verdict $verdict,
    ) {}
}
