<?php

namespace App\Finance;

/**
 * Immutable money amount in integer cents (USD). Never uses floats.
 */
final class Money
{
    private const AMOUNT_PATTERN = '/^([0-9]{1,9})(?:[.,]([0-9]{1,2}))?\z/';

    private function __construct(public readonly int $cents) {}

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    /**
     * Parse a non-negative amount typed by the user: "12", "12.5", "12,50".
     * Dot or comma as decimal separator, up to 2 decimals, no thousands separator.
     */
    public static function parse(string $input): self
    {
        $value = trim($input);

        return new self(self::parseUnsigned($value, $value));
    }

    /**
     * Like parse(), but accepts an optional leading "-" (opening balances of
     * accounts that are not credit cards).
     */
    public static function parseSigned(string $input): self
    {
        $value = trim($input);

        if (str_starts_with($value, '-')) {
            return new self(-self::parseUnsigned(substr($value, 1), $value));
        }

        return new self(self::parseUnsigned($value, $value));
    }

    /**
     * Convert an already trimmed unsigned amount to cents.
     */
    private static function parseUnsigned(string $value, string $original): int
    {
        if (preg_match(self::AMOUNT_PATTERN, $value, $matches) !== 1) {
            throw new FinanceException(
                "Monto inválido: \"{$original}\". Usa solo números, con punto o coma para hasta 2 decimales y sin separador de miles (por ejemplo 1234.56)."
            );
        }

        $units = (int) $matches[1];
        $fraction = (int) str_pad($matches[2] ?? '', 2, '0', STR_PAD_RIGHT);

        return $units * 100 + $fraction;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    /**
     * Single presentation format: always 2 decimals, comma thousands separator
     * and dot decimal separator (en-US), e.g. "1,234.56", "-1.50".
     * Pure string/integer arithmetic.
     */
    public function format(): string
    {
        $negative = $this->cents < 0;
        $digits = str_pad(ltrim((string) $this->cents, '-'), 3, '0', STR_PAD_LEFT);

        $units = substr($digits, 0, -2);
        $decimals = substr($digits, -2);
        $grouped = strrev(implode(',', str_split(strrev($units), 3)));

        return ($negative ? '-' : '').$grouped.'.'.$decimals;
    }
}
