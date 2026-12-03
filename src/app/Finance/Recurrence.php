<?php

namespace App\Finance;

enum Recurrence: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Once = 'once';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Mensual',
            self::Yearly => 'Anual',
            self::Once => 'Pago único',
        };
    }
}
