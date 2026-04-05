<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\QuotationType;
use App\Model\Enum\SecurityCategory;

class Security
{
    public int $positionId;
    public ?int $valorNumber = null;
    public ?string $isin = null;
    public string $country;
    public ?string $city = null;
    public string $currency;
    public QuotationType $quotationType = QuotationType::PIECE;
    public ?string $nominalValue = null;
    public SecurityCategory $securityCategory;
    public ?string $securityType = null;
    public string $securityName;

    public ?SecurityTaxValue $taxValue = null;
    /** @var SecurityPayment[] */
    public array $payments = [];
    /** @var SecurityStock[] */
    public array $stocks = [];
}
