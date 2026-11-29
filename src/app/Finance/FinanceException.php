<?php

namespace App\Finance;

use DomainException;

/**
 * Single domain exception for the finance module. Messages are in Spanish
 * because they are shown to the user.
 */
class FinanceException extends DomainException {}
