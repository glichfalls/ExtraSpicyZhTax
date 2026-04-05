<?php

declare(strict_types=1);

namespace App\Model;

class LiabilityPayment
{
    public \DateTimeImmutable $paymentDate;
    public ?string $name = null;
    public string $amountCurrency;
    public ?string $amount = null;
    public ?string $exchangeRate = null;
    public string $grossRevenueB;
}
