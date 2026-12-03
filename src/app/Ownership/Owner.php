<?php

namespace App\Ownership;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * Who owns the domain rows being read or written: the explicit context set
 * with Owner::actAs() (console, queue, tests) or else the authenticated user.
 * There is no fallback: without an owner, domain queries and inserts fail.
 *
 * The explicit context lives in the request-scoped OwnerContext (reset on
 * every request and job), never in static state.
 */
final class Owner
{
    /**
     * Id of the current owner, or null when there is none.
     */
    public static function id(): ?int
    {
        $explicit = app(OwnerContext::class)->userId;

        if ($explicit !== null) {
            return $explicit;
        }

        $id = Auth::id();

        return $id === null ? null : (int) $id;
    }

    /**
     * Id of the current owner; fails closed when there is none.
     */
    public static function requireId(): int
    {
        return self::id() ?? throw new MissingOwnerException;
    }

    /**
     * Run $callback acting as $user (console commands, jobs and tests).
     * The previous context is restored afterwards, even on errors.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function actAs(User|int $user, Closure $callback): mixed
    {
        $context = app(OwnerContext::class);
        $previous = $context->userId;
        $context->userId = $user instanceof User ? $user->id : $user;

        try {
            return $callback();
        } finally {
            $context->userId = $previous;
        }
    }
}
