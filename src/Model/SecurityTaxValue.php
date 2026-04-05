<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\QuotationType;

class SecurityTaxValue
{
    public \DateTimeImmutable $referenceDate;
    public ?string $name = null;
    public QuotationType $quotationType = QuotationType::PIECE;
    public string $quantity;
    public string $balanceCurrency;
    public ?string $unitPrice = null;
    public ?string $balance = null;
    public ?string $exchangeRate = null;
    public ?string $value = null;
    public bool $kursliste = false;
}
