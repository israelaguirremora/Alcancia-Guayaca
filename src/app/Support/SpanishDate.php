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
}
