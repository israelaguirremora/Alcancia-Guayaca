<?php

namespace App\Models;

use App\Ownership\BelongsToUser;
use App\Finance\AmountMode;
use App\Finance\DurationUnit;
use App\Finance\Nature;
use App\Finance\PaymentKind;
use App\Finance\Recurrence;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What is expected, how often, for how long and for how much. Its
 * occurrences are computed (App\Finance\OccurrenceCalculator); mutations go
 * through App\Finance\ScheduledPaymentService.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property PaymentKind $kind
 * @property Recurrence $recurrence
 * @property Carbon $starts_on
 * @property int $day_from
 * @property int $day_to
 * @property int|null $duration_value
 * @property DurationUnit|null $duration_unit
 * @property AmountMode $amount_mode
 * @property int $amount_min_cents
 * @property int|null $amount_max_cents
 * @property int|null $account_id
 * @property int|null $category_id
 * @property Nature|null $nature
 * @property int $alert_days_before
 * @property int|null $fee_amount_cents default transfer fee (expenses and contributions)
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'name', 'kind', 'recurrence', 'starts_on', 'day_from', 'day_to', 'duration_value', 'duration_unit',
    'amount_mode', 'amount_min_cents', 'amount_max_cents', 'account_id', 'category_id', 'nature', 'alert_days_before', 'fee_amount_cents', 'archived_at',
])]
class PaymentTemplate extends Model
{
    use BelongsToUser;

    protected function casts(): array
    {
        return [
            'kind' => PaymentKind::class,
            'recurrence' => Recurrence::class,
            'starts_on' => 'date',
            'day_from' => 'integer',
            'day_to' => 'integer',
            'duration_value' => 'integer',
            'duration_unit' => DurationUnit::class,
            'amount_mode' => AmountMode::class,
            'amount_min_cents' => 'integer',
            'amount_max_cents' => 'integer',
            'nature' => Nature::class,
            'alert_days_before' => 'integer',
            'fee_amount_cents' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<PaymentOccurrence, $this> */
    public function occurrences(): HasMany
    {
        return $this->hasMany(PaymentOccurrence::class);
    }

    /** @param Builder<PaymentTemplate> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @param Builder<PaymentTemplate> $query */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isRange(): bool
    {
        return $this->amount_mode === AmountMode::Range;
    }
}
