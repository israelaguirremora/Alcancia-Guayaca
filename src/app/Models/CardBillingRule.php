<?php

namespace App\Models;

use App\Ownership\BelongsToUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Billing calendar of a credit card, kept as history. Mutations go through
 * App\Finance\CardBillingService.
 *
 * @property int $id
 * @property int $user_id
 * @property int $account_id
 * @property int $cutoff_day
 * @property int $payment_due_day
 * @property int $alert_days_before
 * @property Carbon $effective_from
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'account_id', 'cutoff_day', 'payment_due_day', 'alert_days_before', 'effective_from'])]
class CardBillingRule extends Model
{
    use BelongsToUser;

    protected function casts(): array
    {
        return [
            'cutoff_day' => 'integer',
            'payment_due_day' => 'integer',
            'alert_days_before' => 'integer',
            'effective_from' => 'date',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
