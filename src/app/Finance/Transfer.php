<?php

namespace App\Finance;

use App\Models\Transaction;

/**
 * The two rows of a transfer, linked by the same transfer_id.
 */
final class Transfer
{
    public function __construct(
        public readonly string $id,
        public readonly Transaction $out,
        public readonly Transaction $in,
    ) {}
}
