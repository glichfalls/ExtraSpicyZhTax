<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\QuotationType;

class SecurityPayment
{
    public \DateTimeImmutable $paymentDate;
    public ?\DateTimeImmutable $exDate = null;
    public ?string $name = null;
    public QuotationType $quotationType = QuotationType::PIECE;
    public string $quantity;
    public string $amountCurrency;
    public ?string $amountPerUnit = null;
    public ?string $amount = null;
    public ?string $exchangeRate = null;
    public ?string $grossRevenueA = null;
    public ?string $grossRevenueB = null;
    public ?string $withHoldingTaxClaim = null;
    public ?string $lumpSumTaxCreditPercent = null;
    public ?string $lumpSumTaxCreditAmount = null;
    public ?string $nonRecoverableTaxPercent = null;
    public ?string $nonRecoverableTaxAmount = null;
    public ?string $additionalWithHoldingTaxUSA = null;
    public ?string $sign = null;
    public bool $kursliste = false;
}
