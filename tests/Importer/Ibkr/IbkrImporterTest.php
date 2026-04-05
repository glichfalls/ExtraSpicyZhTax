<?php

declare(strict_types=1);

namespace App\Tests\Importer\Ibkr;

use App\Importer\Ibkr\IbkrImporter;
use App\Model\Enum\SecurityCategory;
use PHPUnit\Framework\TestCase;

class IbkrImporterTest extends TestCase
{
    private IbkrImporter $importer;

    protected function setUp(): void
    {
        $this->importer = new IbkrImporter();
    }

    public function testSupports(): void
    {
        $this->assertSame('ibkr', $this->importer->supports());
    }

    public function testImportCsv(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $this->assertSame(2024, $statement->taxPeriod);
        $this->assertSame('2024-01-01', $statement->periodFrom->format('Y-m-d'));
        $this->assertSame('2024-12-31', $statement->periodTo->format('Y-m-d'));
        $this->assertSame('Interactive Brokers', $statement->institution->name);
    }

    public function testImportParsesClient(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $this->assertCount(1, $statement->clients);
        $this->assertSame('U1234567', $statement->clients[0]->clientNumber);
    }

    public function testImportParsesSecurities(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $this->assertCount(1, $statement->depots);
        $securities = $statement->depots[0]->securities;
        $this->assertCount(3, $securities);

        // AAPL
        $aapl = $securities[0];
        $this->assertSame('APPLE INC', $aapl->securityName);
        $this->assertSame('US0378331005', $aapl->isin);
        $this->assertSame('US', $aapl->country);
        $this->assertSame('USD', $aapl->currency);
        $this->assertSame(SecurityCategory::SHARE, $aapl->securityCategory);
        $this->assertSame('100', $aapl->taxValue->quantity);
        $this->assertSame('192.53', $aapl->taxValue->unitPrice);

        // NESN
        $nesn = $securities[1];
        $this->assertSame('NESTLE SA-REG', $nesn->securityName);
        $this->assertSame('CH0038863350', $nesn->isin);
        $this->assertSame('CH', $nesn->country);
        $this->assertSame('CHF', $nesn->currency);

        // MSFT
        $msft = $securities[2];
        $this->assertSame('MICROSOFT CORP', $msft->securityName);
        $this->assertSame('US5949181045', $msft->isin);
    }

    public function testImportParsesTrades(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $aapl = $statement->depots[0]->securities[0];
        $this->assertCount(2, $aapl->stocks);

        $firstTrade = $aapl->stocks[0];
        $this->assertTrue($firstTrade->mutation); // buy
        $this->assertSame('Kauf', $firstTrade->name);
        $this->assertSame('50', $firstTrade->quantity);
        $this->assertSame('171.00', $firstTrade->unitPrice);
        $this->assertSame('2024-03-15', $firstTrade->referenceDate->format('Y-m-d'));
    }

    public function testImportParsesDividends(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $aapl = $statement->depots[0]->securities[0];
        $this->assertCount(2, $aapl->payments);

        $firstDiv = $aapl->payments[0];
        $this->assertSame('2024-02-15', $firstDiv->paymentDate->format('Y-m-d'));
        $this->assertSame('24.00', $firstDiv->amount);
        $this->assertSame('USD', $firstDiv->amountCurrency);
        // US stock → grossRevenueB, not A
        $this->assertSame('0', $firstDiv->grossRevenueA);
        $this->assertSame('24.00', $firstDiv->grossRevenueB);
        // US withholding tax matched
        $this->assertSame('3.60', $firstDiv->additionalWithHoldingTaxUSA);
    }

    public function testImportParsesSwissDividend(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $nesn = $statement->depots[0]->securities[1];
        $this->assertCount(1, $nesn->payments);

        $div = $nesn->payments[0];
        $this->assertSame('150.00', $div->amount);
        // Swiss stock → grossRevenueA with 35% withholding claim
        $this->assertSame('150.00', $div->grossRevenueA);
        $this->assertSame('0', $div->grossRevenueB);
        $this->assertSame('52.50', $div->withHoldingTaxClaim);
    }

    public function testImportParsesCashBalances(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $this->assertCount(2, $statement->bankAccounts);

        $usd = $statement->bankAccounts[0];
        $this->assertSame('IBKR Cash USD', $usd->bankAccountName);
        $this->assertSame('USD', $usd->bankAccountCurrency);
        $this->assertSame('5432.10', $usd->taxValue->balance);

        $chf = $statement->bankAccounts[1];
        $this->assertSame('IBKR Cash CHF', $chf->bankAccountName);
        $this->assertSame('CHF', $chf->bankAccountCurrency);
        $this->assertSame('1234.56', $chf->taxValue->balance);
    }

    public function testImportParsesFees(): void
    {
        $fixture = __DIR__ . '/../../fixtures/ibkr_sample.csv';
        $statement = $this->importer->import($fixture, 2024);

        $this->assertCount(1, $statement->expenses);
        $this->assertSame('10.00', $statement->expenses[0]->expenses);
        $this->assertSame(22, $statement->expenses[0]->expenseType);
    }
}
