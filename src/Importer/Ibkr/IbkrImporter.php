<?php

declare(strict_types=1);

namespace App\Importer\Ibkr;

use App\Importer\ImporterInterface;
use App\Model\BankAccount;
use App\Model\BankAccountTaxValue;
use App\Model\Client;
use App\Model\Depot;
use App\Model\Enum\QuotationType;
use App\Model\Enum\SecurityCategory;
use App\Model\Expense;
use App\Model\Institution;
use App\Model\Security;
use App\Model\SecurityPayment;
use App\Model\SecurityStock;
use App\Model\SecurityTaxValue;
use App\Model\TaxStatement;

class IbkrImporter implements ImporterInterface
{
    private const INSTITUTION_NAME = 'Interactive Brokers';

    /** Map IBKR asset category strings to our SecurityCategory enum */
    private const ASSET_CATEGORY_MAP = [
        'Stocks' => SecurityCategory::SHARE,
        'Equity and Index Options' => SecurityCategory::OPTION,
        'Bonds' => SecurityCategory::BOND,
        'Warrant' => SecurityCategory::OPTION,
        'Forex' => SecurityCategory::OTHER,
        'Funds' => SecurityCategory::FUND,
        'Options' => SecurityCategory::OPTION,
        'Futures' => SecurityCategory::DEVT,
        'CFDs' => SecurityCategory::OTHER,
    ];

    private IbkrActivityParser $parser;

    public function __construct()
    {
        $this->parser = new IbkrActivityParser();
    }

    public function supports(): string
    {
        return 'ibkr';
    }

    public function import(string $filePath, int $taxYear): TaxStatement
    {
        $sections = $this->parser->parse($filePath);

        $statement = new TaxStatement();
        $statement->taxPeriod = $taxYear;
        $statement->periodFrom = new \DateTimeImmutable("$taxYear-01-01");
        $statement->periodTo = new \DateTimeImmutable("$taxYear-12-31");
        $statement->creationDate = new \DateTimeImmutable();
        $statement->institution = new Institution(self::INSTITUTION_NAME);

        $accountId = $this->extractAccountId($sections);
        $statement->id = $this->buildStatementId($accountId, $taxYear);
        $statement->clients[] = new Client($accountId);

        // Build a symbol → instrument info lookup
        $instrumentInfo = $this->buildInstrumentInfo($sections);

        // Parse sections into model
        $depot = new Depot($accountId);
        $securitiesBySymbol = [];

        $this->parseOpenPositions($sections, $instrumentInfo, $securitiesBySymbol, $taxYear);
        $this->parseTrades($sections, $instrumentInfo, $securitiesBySymbol);
        $this->parseDividendsAndWithholding($sections, $instrumentInfo, $securitiesBySymbol, $taxYear);

        // Assign position IDs and add to depot
        $positionId = 1;
        foreach ($securitiesBySymbol as $security) {
            $security->positionId = $positionId++;
            $depot->securities[] = $security;
        }
        $statement->depots[] = $depot;

        // Cash balances
        $this->parseCashBalances($sections, $statement, $taxYear);

        // Fees
        $this->parseFees($sections, $statement);

        return $statement;
    }

    /**
     * Extract account ID from the Account Information section.
     */
    private function extractAccountId(array $sections): string
    {
        foreach ($sections['Account Information'] ?? [] as $row) {
            $fieldName = $row['Field Name'] ?? '';
            $fieldValue = $row['Field Value'] ?? '';
            if (str_contains(strtolower($fieldName), 'account')) {
                return $fieldValue;
            }
        }

        // Fallback: try Statement section
        foreach ($sections['Statement'] ?? [] as $row) {
            $fieldName = $row['Field Name'] ?? '';
            $fieldValue = $row['Field Value'] ?? '';
            if (str_contains(strtolower($fieldName), 'account')) {
                return $fieldValue;
            }
        }

        return 'UNKNOWN';
    }

    /**
     * Build symbol → {isin, country, description, assetCategory, conid} lookup
     * from the Financial Instrument Information section.
     */
    private function buildInstrumentInfo(array $sections): array
    {
        $info = [];

        foreach ($sections['Financial Instrument Information'] ?? [] as $row) {
            $symbol = $row['Symbol'] ?? '';
            if ($symbol === '') {
                continue;
            }

            $securityId = $row['Security ID'] ?? '';
            $isin = '';
            // Security ID is typically the ISIN (12 chars, starts with 2 letters)
            if (strlen($securityId) === 12 && ctype_alpha(substr($securityId, 0, 2))) {
                $isin = $securityId;
            }

            $info[$symbol] = [
                'isin' => $isin,
                'country' => $isin !== '' ? substr($isin, 0, 2) : '',
                'description' => $row['Description'] ?? $symbol,
                'assetCategory' => $row['Asset Category'] ?? 'Stocks',
                'conid' => $row['Conid'] ?? '',
            ];
        }

        return $info;
    }

    /**
     * Get or create a Security in the lookup by symbol.
     */
    private function getOrCreateSecurity(
        string $symbol,
        array $instrumentInfo,
        array &$securitiesBySymbol,
        ?string $assetCategory = null,
        ?string $currency = null,
    ): Security {
        if (isset($securitiesBySymbol[$symbol])) {
            return $securitiesBySymbol[$symbol];
        }

        $info = $instrumentInfo[$symbol] ?? [];
        $security = new Security();
        $security->securityName = substr($info['description'] ?? $symbol, 0, 60);
        $security->currency = $currency ?? 'USD';
        $security->country = $info['country'] ?? 'US';

        if (($info['isin'] ?? '') !== '') {
            $security->isin = $info['isin'];
        }

        $category = $assetCategory ?? $info['assetCategory'] ?? 'Stocks';
        $security->securityCategory = self::ASSET_CATEGORY_MAP[$category] ?? SecurityCategory::OTHER;

        $securitiesBySymbol[$symbol] = $security;

        return $security;
    }

    private function parseOpenPositions(
        array $sections,
        array $instrumentInfo,
        array &$securitiesBySymbol,
        int $taxYear,
    ): void {
        foreach ($sections['Open Positions'] ?? [] as $row) {
            $symbol = $row['Symbol'] ?? '';
            $dataDisc = $row['DataDiscriminator'] ?? '';
            $assetCategory = $row['Asset Category'] ?? '';

            if ($symbol === '' || $dataDisc === 'Total' || $assetCategory === '') {
                continue;
            }

            $currency = $row['Currency'] ?? 'USD';
            $security = $this->getOrCreateSecurity($symbol, $instrumentInfo, $securitiesBySymbol, $assetCategory, $currency);

            $quantity = $row['Quantity'] ?? '0';
            $closePrice = $row['Close Price'] ?? '0';
            $value = $row['Value'] ?? '0';

            $taxValue = new SecurityTaxValue();
            $taxValue->referenceDate = new \DateTimeImmutable("$taxYear-12-31");
            $taxValue->quotationType = QuotationType::PIECE;
            $taxValue->quantity = $this->normalizeNumber($quantity);
            $taxValue->balanceCurrency = $currency;
            $taxValue->unitPrice = $this->normalizeNumber($closePrice);
            $taxValue->balance = $this->normalizeNumber($value);
            // value and exchangeRate will be set by the calculator (Kursliste enrichment)

            $security->taxValue = $taxValue;
        }
    }

    private function parseTrades(
        array $sections,
        array $instrumentInfo,
        array &$securitiesBySymbol,
    ): void {
        foreach ($sections['Trades'] ?? [] as $row) {
            $symbol = $row['Symbol'] ?? '';
            $dataDisc = $row['DataDiscriminator'] ?? '';
            $assetCategory = $row['Asset Category'] ?? '';
            $dateTime = $row['Date/Time'] ?? '';

            if ($symbol === '' || $dataDisc !== 'Order' || $assetCategory === '') {
                continue;
            }

            // Skip forex trades
            if (strtolower($assetCategory) === 'forex') {
                continue;
            }

            $currency = $row['Currency'] ?? 'USD';
            $security = $this->getOrCreateSecurity($symbol, $instrumentInfo, $securitiesBySymbol, $assetCategory, $currency);

            $quantity = $this->normalizeNumber($row['Quantity'] ?? '0');
            $tradePrice = $this->normalizeNumber($row['T. Price'] ?? '0');
            $proceeds = $this->normalizeNumber($row['Proceeds'] ?? '0');

            $isBuy = bccomp($quantity, '0', 10) > 0;

            $stock = new SecurityStock();
            $stock->referenceDate = $this->parseDate($dateTime);
            $stock->mutation = $isBuy;
            $stock->name = $isBuy ? 'Kauf' : 'Verkauf';
            $stock->quotationType = QuotationType::PIECE;
            $stock->quantity = ltrim($quantity, '-'); // absolute value
            $stock->balanceCurrency = $currency;
            $stock->unitPrice = ltrim($tradePrice, '-');
            $stock->balance = ltrim($proceeds, '-');

            $security->stocks[] = $stock;
        }
    }

    private function parseDividendsAndWithholding(
        array $sections,
        array $instrumentInfo,
        array &$securitiesBySymbol,
        int $taxYear,
    ): void {
        // First collect withholding tax entries keyed by symbol + date for matching
        $withholdingByKey = [];
        foreach ($sections['Withholding Tax'] ?? [] as $row) {
            $description = $row['Description'] ?? '';
            $date = $row['Date'] ?? '';
            $amount = $row['Amount'] ?? '0';
            $currency = $row['Currency'] ?? '';

            if ($date === '' || str_starts_with($currency, 'Total')) {
                continue;
            }

            $symbol = $this->extractSymbolFromDescription($description);
            $key = $symbol . '|' . $date;
            // Withholding tax amounts are negative in IBKR — store as positive
            $withholdingByKey[$key] = [
                'amount' => ltrim($this->normalizeNumber($amount), '-'),
                'currency' => $currency,
            ];
        }

        // Now parse dividends and match with withholding
        foreach ($sections['Dividends'] ?? [] as $row) {
            $description = $row['Description'] ?? '';
            $date = $row['Date'] ?? '';
            $amount = $row['Amount'] ?? '0';
            $currency = $row['Currency'] ?? '';

            if ($date === '' || str_starts_with($currency, 'Total')) {
                continue;
            }

            $symbol = $this->extractSymbolFromDescription($description);
            $isin = $this->extractIsinFromDescription($description);

            if ($symbol === '') {
                continue;
            }

            $security = $this->getOrCreateSecurity($symbol, $instrumentInfo, $securitiesBySymbol, null, $currency);

            // If we found an ISIN in the description and the security doesn't have one yet, set it
            if ($isin !== '' && $security->isin === null) {
                $security->isin = $isin;
                $security->country = substr($isin, 0, 2);
            }

            $grossAmount = $this->normalizeNumber($amount);

            $payment = new SecurityPayment();
            $payment->paymentDate = $this->parseDate($date);
            $payment->name = $this->cleanDividendDescription($description);
            $payment->quotationType = QuotationType::PIECE;
            $payment->quantity = '0'; // Not available in standard statement
            $payment->amountCurrency = $currency;
            $payment->amount = $grossAmount;

            // Classify as Swiss (A) or foreign (B) based on country
            $country = $security->country;
            if ($country === 'CH') {
                $payment->grossRevenueA = $grossAmount;
                $payment->grossRevenueB = '0';
                // Swiss Verrechnungssteuer: 35%
                $payment->withHoldingTaxClaim = $this->multiply($grossAmount, '0.35');
            } else {
                $payment->grossRevenueA = '0';
                $payment->grossRevenueB = $grossAmount;
                $payment->withHoldingTaxClaim = '0';
            }

            // Match withholding tax
            $key = $symbol . '|' . $date;
            if (isset($withholdingByKey[$key])) {
                $wht = $withholdingByKey[$key];
                // For US securities, the additional withholding tax at treaty rate (15%)
                if ($country === 'US') {
                    $payment->additionalWithHoldingTaxUSA = $wht['amount'];
                }
                unset($withholdingByKey[$key]);
            }

            $security->payments[] = $payment;
        }
    }

    private function parseCashBalances(array $sections, TaxStatement $statement, int $taxYear): void
    {
        // Extract ending cash from Cash Report section
        foreach ($sections['Cash Report'] ?? [] as $row) {
            $summary = $row['Currency Summary'] ?? '';
            $currency = $row['Currency'] ?? '';

            if ($summary !== 'Ending Cash' || $currency === '' || str_starts_with($currency, 'Base') || str_starts_with($currency, 'Total')) {
                continue;
            }

            $total = $row['Total'] ?? '0';
            $normalizedTotal = $this->normalizeNumber($total);

            if (bccomp($normalizedTotal, '0', 2) === 0) {
                continue;
            }

            $account = new BankAccount();
            $account->bankAccountName = "IBKR Cash $currency";
            $account->bankAccountCountry = 'US';
            $account->bankAccountCurrency = $currency;

            $taxValue = new BankAccountTaxValue();
            $taxValue->referenceDate = new \DateTimeImmutable("$taxYear-12-31");
            $taxValue->balanceCurrency = $currency;
            $taxValue->balance = $normalizedTotal;
            $taxValue->value = $normalizedTotal; // CHF conversion done later by calculator

            $account->taxValue = $taxValue;
            $statement->bankAccounts[] = $account;
        }

        // Fallback: try Forex Balances section
        if ($statement->bankAccounts === [] && isset($sections['Forex Balances'])) {
            foreach ($sections['Forex Balances'] as $row) {
                $currency = $row['Currency'] ?? '';
                $quantity = $row['Quantity'] ?? '0';

                if ($currency === '' || str_starts_with($currency, 'Total')) {
                    continue;
                }

                $normalizedQty = $this->normalizeNumber($quantity);
                if (bccomp($normalizedQty, '0', 2) === 0) {
                    continue;
                }

                $account = new BankAccount();
                $account->bankAccountName = "IBKR Cash $currency";
                $account->bankAccountCountry = 'US';
                $account->bankAccountCurrency = $currency;

                $taxValue = new BankAccountTaxValue();
                $taxValue->referenceDate = new \DateTimeImmutable("$taxYear-12-31");
                $taxValue->balanceCurrency = $currency;
                $taxValue->balance = $normalizedQty;
                $taxValue->value = $normalizedQty;

                $account->taxValue = $taxValue;
                $statement->bankAccounts[] = $account;
            }
        }
    }

    private function parseFees(array $sections, TaxStatement $statement): void
    {
        $totalFees = '0';

        foreach ($sections['Fees'] ?? [] as $row) {
            $amount = $row['Amount'] ?? '0';
            $currency = $row['Currency'] ?? '';

            if ($currency === '' || str_starts_with($currency, 'Total')) {
                continue;
            }

            $normalizedAmount = ltrim($this->normalizeNumber($amount), '-');
            $totalFees = bcadd($totalFees, $normalizedAmount, 2);
        }

        if (bccomp($totalFees, '0', 2) > 0) {
            $expense = new Expense();
            $expense->name = 'IBKR Fees';
            $expense->amountCurrency = 'USD'; // Will be converted by calculator
            $expense->expenses = $totalFees;
            $expense->expensesDeductible = $totalFees;
            $expense->expenseType = 22; // Depot fees
            $statement->expenses[] = $expense;
        }
    }

    /**
     * Extract symbol from IBKR dividend/withholding description.
     * Format: "SYMBOL(ISIN) Cash Dividend ..." or "SYMBOL Cash Dividend ..."
     */
    private function extractSymbolFromDescription(string $description): string
    {
        // Match "SYMBOL(" or "SYMBOL " at the start
        if (preg_match('/^([A-Z0-9.]+)\s*[\(| ]/', $description, $matches)) {
            return $matches[1];
        }

        // Fallback: first word
        $parts = explode(' ', $description, 2);
        return $parts[0] ?? '';
    }

    /**
     * Extract ISIN from IBKR description.
     * Format: "SYMBOL(US1234567890) Cash Dividend ..."
     */
    private function extractIsinFromDescription(string $description): string
    {
        if (preg_match('/\(([A-Z]{2}[A-Z0-9]{10})\)/', $description, $matches)) {
            return $matches[1];
        }

        return '';
    }

    /**
     * Clean dividend description for display.
     */
    private function cleanDividendDescription(string $description): string
    {
        // Remove the ISIN part: "MO(US02209S1033) Cash Dividend..." → "Cash Dividend..."
        $cleaned = preg_replace('/^[A-Z0-9.]+\([^)]+\)\s*/', '', $description);
        return substr(trim($cleaned), 0, 200);
    }

    private function parseDate(string $dateString): \DateTimeImmutable
    {
        // IBKR uses "YYYY-MM-DD" or "YYYY-MM-DD, HH:MM:SS" or "YYYYMMDD"
        $dateString = trim(explode(',', $dateString)[0]);
        $dateString = trim(explode(';', $dateString)[0]);

        $formats = ['Y-m-d', 'Ymd', 'm/d/Y', 'd.m.Y'];
        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $dateString);
            if ($date !== false) {
                return $date->setTime(0, 0);
            }
        }

        return new \DateTimeImmutable($dateString);
    }

    /**
     * Normalize a number string: remove thousands separators, handle commas as decimal points.
     */
    private function normalizeNumber(string $value): string
    {
        $value = trim($value);
        if ($value === '' || $value === '--') {
            return '0';
        }

        // Remove currency symbols and spaces
        $value = preg_replace('/[^0-9.,\-]/', '', $value);

        // If both comma and dot exist, the last one is the decimal separator
        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                // 1.234,56 format
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                // 1,234.56 format
                $value = str_replace(',', '', $value);
            }
        } elseif ($lastComma !== false) {
            // Could be "1,234" or "1,5" — check if comma is a thousands separator
            $afterComma = substr($value, $lastComma + 1);
            if (strlen($afterComma) === 3 && substr_count($value, ',') === 1) {
                // Ambiguous, but IBKR typically uses dot as decimal — treat as thousands
                $value = str_replace(',', '', $value);
            } else {
                $value = str_replace(',', '.', $value);
            }
        }

        return $value ?: '0';
    }

    private function multiply(string $a, string $b): string
    {
        return bcmul($a, $b, 2);
    }

    private function buildStatementId(string $accountId, int $taxYear): string
    {
        $orgId = '00000';
        $customerId = str_pad(substr($accountId, 0, 14), 14, '0', STR_PAD_LEFT);
        $date = $taxYear . '1231';
        $seq = '01';

        return "CH{$orgId}{$customerId}{$date}{$seq}";
    }
}
