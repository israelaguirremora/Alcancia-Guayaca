<?php

namespace App\Ownership;

use LogicException;

/**
 * A domain row was being created for, or moved to, another user.
 */
class OwnerMismatchException extends LogicException
{
    public function __construct()
    {
        parent::__construct('Un registro de dominio no puede pertenecer a otro usuario.');
    }
}
