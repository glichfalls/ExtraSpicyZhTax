<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\QuotationType;

class SecurityStock
{
    public \DateTimeImmutable $referenceDate;
    public bool $mutation; // true = buy (Kauf), false = sell (Verkauf)
    public ?string $name = null;
    public QuotationType $quotationType = QuotationType::PIECE;
    public string $quantity; // absolute value
    public string $balanceCurrency;
    public ?string $unitPrice = null;
    public ?string $balance = null;
    public ?string $exchangeRate = null;
    public ?string $value = null;
}
