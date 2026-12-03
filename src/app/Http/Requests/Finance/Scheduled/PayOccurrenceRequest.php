<?php

namespace App\Http\Requests\Finance\Scheduled;

use App\Finance\PaymentInput;
use App\Finance\PaymentKind;
use App\Http\Requests\Finance\MovementRequest;
use App\Models\PaymentTemplate;

/**
 * Paying an occurrence uses the movement form and its rules. The movement
 * type is forced by the template kind (a "type" field sent by the client is
 * ignored): expense, income, or a transfer for a contribution.
 */
class PayOccurrenceRequest extends MovementRequest
{
    public function movementType(): ?string
    {
        /** @var PaymentTemplate $template */
        $template = $this->route('template');

        return match ($template->kind) {
            PaymentKind::Expense => self::EXPENSE,
            PaymentKind::Income => self::INCOME,
            PaymentKind::Contribution => self::TRANSFER,
        };
    }

    public function paymentInput(): PaymentInput
    {
        if ($this->movementType() === self::TRANSFER) {
            return new PaymentInput(
                amount: $this->amount(),
                occurredOn: $this->occurredOn(),
                from: $this->fromAccount(),
                to: $this->toAccount(),
                note: $this->note(),
            );
        }

        return new PaymentInput(
            amount: $this->amount(),
            occurredOn: $this->occurredOn(),
            account: $this->account(),
            category: $this->category(),
            nature: $this->nature(),
            note: $this->note(),
        );
    }
}
