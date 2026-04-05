<?php

declare(strict_types=1);

namespace App\Model;

class BankAccountTaxValue
{
    public \DateTimeImmutable $referenceDate;
    public ?string $name = null;
    public string $balanceCurrency;
    public ?string $balance = null;
    public ?string $exchangeRate = null;
    public string $value;
}
