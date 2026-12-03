<?php

namespace App\Ownership;

use LogicException;

/**
 * A domain query or insert ran without an authenticated user or an explicit
 * Owner::actAs() context. The user scope fails closed instead of reading or
 * writing rows of every user.
 */
class MissingOwnerException extends LogicException
{
    public function __construct()
    {
        parent::__construct('Operación de dominio sin usuario: inicia sesión o usa Owner::actAs().');
    }
}
