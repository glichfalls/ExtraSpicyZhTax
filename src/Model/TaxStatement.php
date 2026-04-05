<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\Canton;

class TaxStatement
{
    public string $id;
    public \DateTimeImmutable $creationDate;
    public int $taxPeriod;
    public \DateTimeImmutable $periodFrom;
    public \DateTimeImmutable $periodTo;
    public string $country = 'CH';
    public Canton $canton = Canton::ZH;
    public int $minorVersion = 21;

    public Institution $institution;
    /** @var Client[] */
    public array $clients = [];
    /** @var BankAccount[] */
    public array $bankAccounts = [];
    /** @var Depot[] */
    public array $depots = [];
    /** @var Expense[] */
    public array $expenses = [];
    /** @var LiabilityAccount[] */
    public array $liabilities = [];

    // Totals (computed)
    public string $totalTaxValue = '0';
    public string $totalGrossRevenueA = '0';
    public string $totalGrossRevenueB = '0';
    public string $totalWithHoldingTaxClaim = '0';
}
