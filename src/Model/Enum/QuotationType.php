<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum QuotationType: string
{
    case PIECE = 'PIECE';
    case PERCENT = 'PERCENT';
}
