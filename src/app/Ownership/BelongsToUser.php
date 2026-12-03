<?php

namespace App\Ownership;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Domain models owned by a user: queries (route model binding included) are
 * limited to the current owner, new rows get the owner's user_id, and both
 * fail closed when there is no owner (see Owner).
 *
 * @property int $user_id
 */
trait BelongsToUser
{
    public static function bootBelongsToUser(): void
    {
        static::addGlobalScope(new UserScope);

        static::creating(function (self $model) {
            $owner = Owner::requireId();

            if ($model->user_id === null) {
                $model->user_id = $owner;
            } elseif ((int) $model->user_id !== $owner) {
                throw new OwnerMismatchException;
            }
        });

        static::updating(function (self $model) {
            if ($model->isDirty('user_id')) {
                throw new OwnerMismatchException;
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Explicit, auditable way to skip the user scope. Only for console
     * commands and tests; never in request code.
     *
     * @return Builder<static>
     */
    public static function acrossAllUsers(): Builder
    {
        return static::withoutGlobalScope(UserScope::class);
    }
}
