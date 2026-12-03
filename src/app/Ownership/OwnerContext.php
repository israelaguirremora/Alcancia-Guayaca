<?php

namespace App\Ownership;

/**
 * Explicit owner set by Owner::actAs(). Bound as a scoped instance, so it is
 * reset for every request and queued job.
 */
final class OwnerContext
{
    public ?int $userId = null;
}
