<?php

namespace App\Finance;

enum AmountMode: string
{
    case Fixed = 'fixed';
    case Range = 'range';
}
