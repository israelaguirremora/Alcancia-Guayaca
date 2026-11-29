<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Dates written in Spanish for the UI (Carbon ships the translations).
 */
final class SpanishDate
{
    /** e.g. "1 de diciembre de 2026" */
    public static function long(CarbonInterface $date): string
    {
        return $date->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    }

    /** e.g. "29 nov 2026" */
    public static function short(CarbonInterface $date): string
    {
        return rtrim($date->locale('es')->isoFormat('D MMM'), '.').' '.$date->format('Y');
    }

    /** e.g. "Nov 2026" */
    public static function monthShort(CarbonInterface $date): string
    {
        $month = rtrim($date->locale('es')->isoFormat('MMM'), '.');

        return mb_convert_case(mb_substr($month, 0, 1), MB_CASE_UPPER).mb_substr($month, 1).' '.$date->format('Y');
    }

    /** e.g. "Noviembre de 2026" */
    public static function month(CarbonInterface $date): string
    {
        return mb_convert_case(mb_substr($date->locale('es')->isoFormat('MMMM'), 0, 1), MB_CASE_UPPER)
            .mb_substr($date->locale('es')->isoFormat('MMMM [de] YYYY'), 1);
    }
}
