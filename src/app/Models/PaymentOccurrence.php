<?php

namespace App\Models;

use App\Ownership\BelongsToUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Stored only when the user acted on an occurrence (paid, skipped, adjusted)
 * or when an edit froze a past one. Mutations go through
 * App\Finance\ScheduledPaymentService.
 *
 * @property int $id
 * @property int $user_id
 * @property int $payment_template_id
 * @property Carbon $period
 * @property Carbon|null $due_on_override
 * @property int|null $amount_min_cents_override
 * @property int|null $amount_max_cents_override
 * @property string|null $note
 * @property Carbon|null $skipped_at
 * @property int|null $transaction_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'payment_template_id', 'period', 'due_on_override', 'amount_min_cents_override',
    'amount_max_cents_override', 'note', 'skipped_at', 'transaction_id',
])]
class PaymentOccurrence extends Model
{
    use BelongsToUser;

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'due_on_override' => 'date',
            'amount_min_cents_override' => 'integer',
            'amount_max_cents_override' => 'integer',
            'skipped_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PaymentTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(PaymentTemplate::class, 'payment_template_id');
    }

    /**
     * The linked movement, including a soft deleted one.
     *
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class)->withTrashed();
    }
}
