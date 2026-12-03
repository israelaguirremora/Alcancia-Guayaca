<?php

namespace App\Models;

use App\Ownership\BelongsToUser;
use App\Finance\AccountType;
use App\Finance\FinanceException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Mutations go through App\Finance\AccountService. The balance is never
 * stored: see App\Finance\BalanceCalculator.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property AccountType $type
 * @property int $opening_balance_cents
 * @property bool $counts_as_available
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'name', 'type', 'opening_balance_cents', 'counts_as_available', 'archived_at'])]
class Account extends Model
{
    use BelongsToUser;

    protected static function booted(): void
    {
        // The account type is fixed once the account exists.
        static::updating(function (Account $account) {
            if ($account->isDirty('type')) {
                throw new FinanceException('El tipo de una cuenta no se puede cambiar después de creada.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'opening_balance_cents' => 'integer',
            'counts_as_available' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<CardBillingRule, $this> */
    public function billingRules(): HasMany
    {
        return $this->hasMany(CardBillingRule::class);
    }

    /** @param Builder<Account> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @param Builder<Account> $query */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isCreditCard(): bool
    {
        return $this->type->isCreditCard();
    }
}
