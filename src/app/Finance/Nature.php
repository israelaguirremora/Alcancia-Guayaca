<?php

namespace App\Finance;

enum Nature: string
{
    case Necessary = 'necessary';
    case Want = 'want';
    case Unforeseen = 'unforeseen';

    public function label(): string
    {
        return match ($this) {
            self::Necessary => 'Necesario',
            self::Want => 'Gusto',
            self::Unforeseen => 'Imprevisto',
        };
    }
}
