<?php

namespace App\Http\Requests\Finance;

/**
 * Only amount, destination account, date and note change: the refunded
 * expense is fixed.
 */
class UpdateRefundRequest extends RefundRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'refund_of_id' => ['prohibited'],
        ];
    }
}
