<?php

namespace App\Models;

use App\Ownership\BelongsToUser;
use App\Finance\Nature;
use App\Finance\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Mutations go through App\Finance\TransactionService. A transfer is two
 * rows (transfer_out and transfer_in) sharing the same transfer_id.
 *
 * @property int $id
 * @property int $user_id
 * @property int $account_id
 * @property int|null $category_id
 * @property TransactionType $type
 * @property int $amount_cents
 * @property Carbon $occurred_on
 * @property Nature|null $nature
 * @property string|null $note
 * @property string|null $transfer_id
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'account_id', 'category_id', 'type', 'amount_cents', 'occurred_on', 'nature', 'note', 'transfer_id'])]
class Transaction extends Model
{
    use BelongsToUser, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'amount_cents' => 'integer',
            'occurred_on' => 'date',
            'nature' => Nature::class,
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

    /** @param Builder<Transaction> $query */
    public function scopeTransfers(Builder $query): void
    {
        $query->whereNotNull('transfer_id');
    }

    /** @param Builder<Transaction> $query */
    public function scopeOfType(Builder $query, TransactionType $type): void
    {
        $query->where('type', $type->value);
    }

    public function isTransfer(): bool
    {
        return $this->type->isTransfer();
    }

    /**
     * Amount with the sign it contributes to the account balance.
     */
    public function signedAmountCents(): int
    {
        return $this->type->sign() * $this->amount_cents;
    }
}
