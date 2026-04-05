<?php

declare(strict_types=1);

namespace App\Model;

class LiabilityAccount
{
    public ?string $iban = null;
    public ?string $bankAccountNumber = null;
    public string $bankAccountName;
    public string $bankAccountCountry;
    public string $bankAccountCurrency;

    public ?LiabilityTaxValue $taxValue = null;
    /** @var LiabilityPayment[] */
    public array $payments = [];
}
