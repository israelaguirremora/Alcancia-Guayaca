<?php

namespace App\Finance;

enum DurationUnit: string
{
    case Days = 'days';
    case Months = 'months';
    case Years = 'years';

    public function label(int $value): string
    {
        return match ($this) {
            self::Days => $value === 1 ? 'día' : 'días',
            self::Months => $value === 1 ? 'mes' : 'meses',
            self::Years => $value === 1 ? 'año' : 'años',
        };
    }
}
