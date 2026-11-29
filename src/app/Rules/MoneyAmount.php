<?php

namespace App\Rules;

use App\Finance\FinanceException;
use App\Finance\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates an amount typed as text with App\Finance\Money and turns its
 * domain error into a field error.
 */
class MoneyAmount implements ValidationRule
{
    public function __construct(private bool $signed = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('El campo :attribute debe ser un monto escrito como texto.');

            return;
        }

        try {
            $this->signed ? Money::parseSigned($value) : Money::parse($value);
        } catch (FinanceException $exception) {
            $fail($exception->getMessage());
        }
    }
}
