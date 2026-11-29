<?php

namespace App\Finance;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Calendar dates for the finance domain, always in America/Guayaquil.
 */
final class FinanceClock
{
    public const TIMEZONE = 'America/Guayaquil';

    /**
     * Today's date (midnight) in America/Guayaquil. Honours Carbon::setTestNow().
     */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * Normalize a date (Y-m-d string or DateTime) to midnight in America/Guayaquil.
     * A DateTime keeps its own calendar day; the time part is discarded.
     */
    public static function toDate(DateTimeInterface|string $date): CarbonImmutable
    {
        $day = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : trim($date);

        if (preg_match('/^\d{4}-\d{2}-\d{2}\z/', $day) !== 1) {
            throw new FinanceException("Fecha inválida: \"{$day}\". Usa el formato AAAA-MM-DD.");
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $day, self::TIMEZONE);

        if ($parsed === false || $parsed->format('Y-m-d') !== $day) {
            throw new FinanceException("Fecha inválida: \"{$day}\".");
        }

        return $parsed;
    }
}
