<?php

declare(strict_types=1);

namespace App\Model;

class BankAccount
{
    public ?string $iban = null;
    public ?string $bankAccountNumber = null;
    public string $bankAccountName;
    public string $bankAccountCountry;
    public string $bankAccountCurrency;

    public ?BankAccountTaxValue $taxValue = null;
    /** @var BankAccountPayment[] */
    public array $payments = [];
}
