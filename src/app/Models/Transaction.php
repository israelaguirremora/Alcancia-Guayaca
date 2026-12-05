<?php

namespace App\Models;

use App\Ownership\BelongsToUser;
use App\Finance\Nature;
use App\Finance\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Mutations go through App\Finance\TransactionService. A transfer is two
 * rows (transfer_out and transfer_in) sharing the same transfer_id. A refund
 * points to its expense through refund_of_id. A transfer fee is an expense
 * row pointing to the movement that caused it (an expense or a transfer_out
 * row) through fee_of_id; it is managed only through that parent.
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
 * @property int|null $refund_of_id
 * @property int|null $fee_of_id
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'account_id', 'category_id', 'type', 'amount_cents', 'occurred_on', 'nature', 'note', 'transfer_id', 'refund_of_id', 'fee_of_id'])]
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

    /**
     * The expense a refund refunds (soft-deleted expenses included, so a
     * refund can always show what it refunded).
     *
     * @return BelongsTo<Transaction, $this>
     */
    public function refundOf(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'refund_of_id')->withTrashed();
    }

    /**
     * Active (not soft-deleted) refunds of an expense.
     *
     * @return HasMany<Transaction, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Transaction::class, 'refund_of_id');
    }

    /**
     * The movement a fee row belongs to (soft-deleted included).
     *
     * @return BelongsTo<Transaction, $this>
     */
    public function feeOf(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'fee_of_id')->withTrashed();
    }

    /**
     * The active fee row of a movement, if any.
     *
     * @return HasOne<Transaction, $this>
     */
    public function fee(): HasOne
    {
        return $this->hasOne(Transaction::class, 'fee_of_id');
    }

    /**
     * The occurrence this movement paid, if any.
     *
     * @return HasOne<PaymentOccurrence, $this>
     */
    public function paidOccurrence(): HasOne
    {
        return $this->hasOne(PaymentOccurrence::class);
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

    public function isRefund(): bool
    {
        return $this->type === TransactionType::Refund;
    }

    public function isFee(): bool
    {
        return $this->fee_of_id !== null;
    }

    /**
     * Amount with the sign it contributes to the account balance.
     */
    public function signedAmountCents(): int
    {
        return $this->type->sign() * $this->amount_cents;
    }
}
