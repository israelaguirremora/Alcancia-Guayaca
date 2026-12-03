<?php

namespace App\Finance;

/**
 * How a paid amount compares with what was expected. A fixed amount is
 * equal, above or below; a range is within, above the maximum or below the
 * minimum. Out of range is a notice, never a block.
 */
final class Verdict
{
    public const EQUAL = 'equal';

    public const WITHIN = 'within';

    public const ABOVE = 'above';

    public const BELOW = 'below';

    private function __construct(
        public readonly string $outcome,
        public readonly string $message,
    ) {}

    public static function for(PaymentKind $kind, int $paidCents, int $minCents, ?int $maxCents): self
    {
        $paid = $kind->verb().' '.Money::fromCents($paidCents)->format();
        $format = fn (int $cents) => Money::fromCents($cents)->format();

        if ($maxCents === null) {
            return match (true) {
                $paidCents === $minCents => new self(self::EQUAL, "{$paid}: igual al monto esperado."),
                $paidCents > $minCents => new self(self::ABOVE, "{$paid}: {$format($paidCents - $minCents)} por encima del monto esperado ({$format($minCents)})."),
                default => new self(self::BELOW, "{$paid}: {$format($minCents - $paidCents)} por debajo del monto esperado ({$format($minCents)})."),
            };
        }

        return match (true) {
            $paidCents > $maxCents => new self(self::ABOVE, "{$paid}: {$format($paidCents - $maxCents)} por encima del máximo ({$format($maxCents)})."),
            $paidCents < $minCents => new self(self::BELOW, "{$paid}: {$format($minCents - $paidCents)} por debajo del mínimo ({$format($minCents)})."),
            default => new self(self::WITHIN, "{$paid}: dentro del rango ({$format($minCents)}–{$format($maxCents)})."),
        };
    }

    public function isOutOfRange(): bool
    {
        return $this->outcome === self::ABOVE || $this->outcome === self::BELOW;
    }
}
