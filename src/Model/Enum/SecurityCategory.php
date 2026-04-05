<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum SecurityCategory: string
{
    case BOND = 'BOND';
    case COINBULL = 'COINBULL';
    case CURRNOTE = 'CURRNOTE';
    case DEVT = 'DEVT';
    case FUND = 'FUND';
    case LIBOSWAP = 'LIBOSWAP';
    case OPTION = 'OPTION';
    case OTHER = 'OTHER';
    case SHARE = 'SHARE';
}
