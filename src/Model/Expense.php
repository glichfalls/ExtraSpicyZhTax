<?php

declare(strict_types=1);

namespace App\Model;

class Expense
{
    public ?\DateTimeImmutable $referenceDate = null;
    public string $name;
    public ?string $iban = null;
    public ?string $bankAccountNumber = null;
    public ?string $depotNumber = null;
    public string $amountCurrency;
    public ?string $amount = null;
    public ?string $exchangeRate = null;
    public string $expenses;
    public ?string $expensesDeductible = null;
    public int $expenseType; // 1-44, 99
}
