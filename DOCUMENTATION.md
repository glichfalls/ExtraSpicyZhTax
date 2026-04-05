# ExtraSpicyZhTax

A PHP tool that imports XLSX exports from various broker accounts and generates eCH-0196 compliant e-Steuerauszug PDFs for import into ZHprivateTax (Zürich canton tax software).

## Overview

Swiss cantonal tax software (ZHprivateTax) can automatically populate the Wertschriftenverzeichnis (Form 340) by importing a specially formatted PDF. This PDF contains embedded PDF417 barcodes that encode an XML payload conforming to the **eCH-0196 v2.2.0** standard. This tool bridges the gap for brokers that don't natively provide e-Steuerauszug PDFs.

### Pipeline

```
XLSX (broker export)
  → Parse & normalize positions, dividends, trades
    → Enrich with ICTax Kursliste (official year-end prices)
      → Generate eCH-0196 XML
        → Encode XML into PDF417 barcodes
          → Render PDF with barcodes + human-readable summary
            → Upload into ZHprivateTax → Form 340 auto-populates
```

---

## Target Brokers

| Broker | Export Format | Notes |
|--------|-------------|-------|
| Interactive Brokers (IBKR) | XLSX / FlexQuery XML | Most common for Swiss expats/self-directed investors |
| Swissquote | XLSX | Swiss online broker |
| Degiro | XLSX | EU-based low-cost broker |
| Charles Schwab | XLSX / PDF statements | US broker, common for RSU/ESPP holders |

Additional brokers can be added by implementing an importer class.

---

## eCH-0196 v2.2.0 Standard

### What is it?

The official Swiss standard for electronic tax statements (e-Steuerauszug). It defines an XML schema that encodes all securities-relevant tax data: holdings, dividends, interest, withholding taxes, liabilities, and expenses.

- **Standard**: [eCH-0196 v2.2.0](https://www.ech.ch/de/ech/ech-0196/2.2.0)
- **Namespace**: `http://www.ech.ch/xmlns/eCH-0196/2`
- **XSD**: `eCH-0196-2-2.xsd`

### Dependent Standards

| Standard | Version | Purpose |
|----------|---------|---------|
| eCH-0007 | 6.0 | Swiss canton abbreviations (ZH, BE, etc.) |
| eCH-0008 | 3.0 | ISO2 country codes |
| eCH-0010 | 7.0 | Person/organisation name and address types |
| eCH-0097 | 4.0 | UID (Unternehmens-Identifikationsnummer) structure |
| eCH-0270 | 1.0.0 | Barcode generation for tax documents |

### XML Structure

The eCH-0196 schema is **attribute-heavy** — most values are XML attributes, not child elements.

```
taxStatement (root)
├── @id                         xs:ID, unique document ID
├── @minorVersion               xs:integer (21 for v2.2)
├── @creationDate               xs:dateTime
├── @taxPeriod                  xs:gYear (e.g. "2025")
├── @periodFrom                 xs:date (e.g. "2025-01-01")
├── @periodTo                   xs:date (e.g. "2025-12-31")
├── @country                    "CH"
├── @canton                     "ZH"
├── @totalTaxValue              xs:decimal
├── @totalGrossRevenueA         xs:decimal (Swiss income, Rubrik A)
├── @totalGrossRevenueB         xs:decimal (Foreign income, Rubrik B)
├── @totalWithHoldingTaxClaim   xs:decimal
│
├── institution                 [1] Bank/broker info
│   ├── @name                   Organisation name
│   ├── @lei                    LEI code (optional, 20 chars)
│   └── uid                     eCH-0097 UID structure (optional)
│       ├── uidOrganisationIdCategorie   "CHE"
│       └── uidOrganisationId            9-digit number
│
├── client                      [1..n] Taxpayer info
│   ├── @clientNumber           max 40 chars
│   ├── @tin                    Tax ID (9-11 chars, optional)
│   ├── @salutation             optional
│   ├── @firstName              optional
│   └── @lastName               optional
│
├── listOfBankAccounts          [0..1]
│   ├── @totalTaxValue / @totalGrossRevenueA / B / @totalWithHoldingTaxClaim
│   └── bankAccount             [0..n]
│       ├── @iban / @bankAccountNumber / @bankAccountName
│       ├── @bankAccountCountry / @bankAccountCurrency
│       ├── taxValue            [0..1] Balance as of 31.12
│       │   ├── @referenceDate / @balanceCurrency / @value
│       │   └── @balance / @exchangeRate (optional)
│       └── payment             [0..n] Interest credits
│           ├── @paymentDate / @amountCurrency
│           └── @grossRevenueA / @grossRevenueB / @withHoldingTaxClaim
│
├── listOfLiabilities           [0..1] Mortgages, loans
│   ├── @totalTaxValue / @totalGrossRevenueB
│   └── liabilityAccount        [0..n]
│       ├── taxValue / payment
│       └── (similar to bankAccount)
│
├── listOfExpenses              [0..1] Depot fees, custody costs
│   ├── @totalExpenses / @totalExpensesDeductible
│   └── expense                 [0..n]
│       ├── @name / @expenseType (1-44, 99)
│       └── @expenses / @expensesDeductible
│
└── listOfSecurities            [0..1]
    ├── @totalTaxValue / @totalGrossRevenueA / B
    ├── @totalWithHoldingTaxClaim
    ├── @totalLumpSumTaxCredit
    ├── @totalNonRecoverableTax
    ├── @totalAdditionalWithHoldingTaxUSA
    ├── @totalGrossRevenueIUP
    ├── @totalGrossRevenueConversion
    │
    └── depot                   [0..n]
        ├── @depotNumber        1-32 chars
        └── security            [0..n]
            ├── @positionId     unique positive integer
            ├── @valorNumber    100-999999999999 (optional)
            ├── @isin           exactly 12 chars (optional)
            ├── @country        ISO2 country code
            ├── @currency       ISO3 currency code
            ├── @quotationType  PIECE | PERCENT
            ├── @securityCategory  see categories below
            ├── @securityType   see types below (optional)
            ├── @securityName   max 60 chars
            │
            ├── taxValue        [0..1] Year-end valuation
            │   ├── @referenceDate    31.12 of tax year
            │   ├── @quotationType    PIECE | PERCENT
            │   ├── @quantity         number of units held
            │   ├── @balanceCurrency  original currency
            │   ├── @unitPrice        price per unit (optional)
            │   ├── @balance          total in original currency (optional)
            │   ├── @exchangeRate     FX rate to CHF (optional)
            │   ├── @value            total in CHF (optional)
            │   └── @kursliste        "1" if from official Kursliste (optional)
            │
            ├── payment         [0..n] Dividends / distributions
            │   ├── @paymentDate / @exDate
            │   ├── @quotationType / @quantity
            │   ├── @amountCurrency / @amountPerUnit / @amount
            │   ├── @exchangeRate
            │   ├── @grossRevenueA    Swiss-source income (CHF)
            │   ├── @grossRevenueB    Foreign-source income (CHF)
            │   ├── @withHoldingTaxClaim  reclaimable withholding tax (CHF)
            │   ├── @lumpSumTaxCredit / @lumpSumTaxCreditPercent / @lumpSumTaxCreditAmount
            │   ├── @nonRecoverableTaxPercent / @nonRecoverableTaxAmount
            │   ├── @additionalWithHoldingTaxUSA
            │   └── @sign             Kursliste sign code (3-4 chars)
            │
            ├── stock           [0..n] Buy/sell transactions
            │   ├── @referenceDate    trade date
            │   ├── @mutation         boolean (true=buy, false=sell)
            │   ├── @name             "Kauf" / "Verkauf"
            │   ├── @quotationType / @quantity (absolute)
            │   ├── @balanceCurrency / @unitPrice / @value
            │   └── @exchangeRate
            │
            └── uid             [0..1] eCH-0097 UID of issuer (optional)
```

### Revenue Classification

| Field | Meaning | Example |
|-------|---------|---------|
| `grossRevenueA` | Swiss-source income eligible for Verrechnungssteuer (35%) reclaim | Dividends from Nestlé, Novartis |
| `grossRevenueB` | Foreign-source income (no Swiss withholding tax claim) | Dividends from Apple, MSFT |
| `withHoldingTaxClaim` | Reclaimable Swiss Verrechnungssteuer amount | 35% of grossRevenueA |
| `additionalWithHoldingTaxUSA` | US additional withholding tax (treaty rate 15%) | 15% of US gross dividends |
| `lumpSumTaxCredit` | DA-1 lump-sum foreign tax credit flag | For treaty countries |

### Security Categories

| Category | Description |
|----------|-------------|
| `SHARE` | Equities (common, preferred, bearer, nominal, etc.) |
| `BOND` | Bonds (straight, convertible, option bonds) |
| `FUND` | Investment funds (accumulation, distribution, real estate) |
| `OPTION` | Options (call, put, phantom) |
| `DEVT` | Structured products, combined products, index baskets |
| `COINBULL` | Precious metals (gold, silver, platinum, palladium coins/bullion) |
| `CURRNOTE` | Currency notes |
| `LIBOSWAP` | LIBOR/swap instruments |
| `OTHER` | Everything else |

### Security Types (Subtypes)

```
SHARE.COMMON, SHARE.PREFERRED, SHARE.NOMINAL, SHARE.BEARER, SHARE.COOP,
SHARE.LIMITED, SHARE.PARTCERT, SHARE.BONUS, SHARE.TRANSFERABLE

BOND.BOND, BOND.CONVERTIBLE, BOND.OPTION

FUND.ACCUMULATION, FUND.DISTRIBUTION, FUND.REALESTATE

OPTION.CALL, OPTION.PUT, OPTION.PHANTOM

DEVT.COMBINEDPRODUCT, DEVT.FUNDSIMILARASSET, DEVT.INDEXBASKET

COINBULL.COINGOLD, COINBULL.GOLD, COINBULL.SILVER, COINBULL.PLATINUM, COINBULL.PALLADIUM

CURRNOTE.CURRENCY, CURRNOTE.CURRYEAR

LIBOSWAP.LIBOR, LIBOSWAP.SWAP
```

### Expense Types

44 defined types (ID 1-44, plus 99=other). Most relevant:
- 1: Stamp duties (Stempelabgaben)
- 2: Transaction costs (Transaktionskosten)
- 14: Brokerage fees (Courtagen)
- 22: Depot fees (Depotgebühren)
- 25: Account fees (Kontogebühren)
- 29: Negative interest
- 31: Flat fees (Pauschalgebühren)

---

## PDF Generation with Barcodes

### Three-Layer PDF Structure

The e-Steuerauszug PDF contains:

1. **Human-readable pages**: Summary of all positions, dividends, tax values
2. **CODE128C 1D barcodes**: On every page header for identification
3. **PDF417 2D barcode pages**: Compressed XML payload, 6 barcodes per page

### 1D Barcode — CODE128C (Page Identification)

Each page has a 16-digit CODE128C barcode in the header:

```
Position:  1-3   4-5   6-10    11-13  14     15     16
Content:   196   22    00000   001    0      0      2
           │     │     │       │      │      │      │
           │     │     │       │      │      │      └── Reading direction
           │     │     │       │      │      └── Orientation (0=landscape)
           │     │     │       │      └── 2D barcode flag (0=no, 1=yes)
           │     │     │       └── Page number (zero-padded)
           │     │     └── Organisation number (5 digits, zero-padded)
           │     └── Version ("22" for v2.2)
           └── Form number (196)
```

**Physical specs:**
- Bar width: 0.3mm
- Bar height: min 7mm
- Rotated -90° (vertical) in top-left area

### 2D Barcode — PDF417 Structured Append (XML Payload)

The complete eCH-0196 XML is compressed and split across multiple PDF417 barcodes.

#### Encoding Process

```
1. Serialize XML to UTF-8 bytes
2. Compress with zlib (DEFLATE, best compression level 9)
3. Generate 4-byte file ID from SHA-256 of "{statementId}_{creationTimestamp}"
   (each byte mapped to range 100-255)
4. Split compressed data into chunks of ~470 bytes
   (capacity per symbol: 13 cols × 35 rows - overhead, in byte compaction: ~470 bytes)
5. Pad last chunk with null bytes to exactly 470 bytes (all symbols must be 35 rows)
6. Encode each chunk as Macro PDF417 (Structured Append) with:
   - Columns: 13
   - Rows: 35 (fixed, all segments identical height)
   - Error correction: Level 4
   - Compaction mode: BYTE (binary)
   - Macro metadata: fileName = document ID, fileId = 4-byte random ID
```

#### PDF Layout (Barcode Pages)

- Page orientation: Landscape A4
- 6 PDF417 barcodes per page, arranged in a single row
- Each barcode rotated 90° clockwise
- Physical barcode dimensions: ~12.18cm wide × 2.8cm tall
- Element width: 0.040-0.042cm
- Element height: 0.08cm
- Margins: Top 5cm, Left 2cm, Right 3cm, Bottom 2cm
- Min spacing between segments: 1cm
- Extra 1cm spacing between segments 3 and 4 (fold line)
- Print scale correction: 1/0.97 (compensates for typical 97% printer scaling)

### Document ID Format

```
{CC}{OrgID}{CustomerID}{YYYYMMDD}{SeqNr}
 CH  00000  XXXXXXXXXXXXXX  20251231  01

CC:         2-char country code (CH)
OrgID:      5-digit clearing number or first 5 of UID (zero-padded)
CustomerID: 14-char alphanumeric (zero-padded)
YYYYMMDD:   Reference date (typically Dec 31 of tax year)
SeqNr:      2-digit sequence number (01, 02, ...)
```

---

## ICTax Kursliste (Official Security Prices)

The Federal Tax Administration (ESTV) publishes official year-end valuations for all securities at [ictax.admin.ch](https://www.ictax.admin.ch/extern/en.html). This is **required** for correct tax values.

### What it provides

- Year-end prices for all securities (by Valor/ISIN)
- Daily and year-end exchange rates for all currencies
- DA-1 rates (lump-sum foreign tax credit percentages by country/security type)
- Kursliste sign codes (dividend type identifiers)

### API Access

```
Base URL: https://www.ictax.admin.ch/extern/api/

1. Get session:   POST /authentication/session.json  → CSRF token
2. List exports:  GET /xml/xmls.json                 → find latest "THIRD.INIT." entry
3. Download:      GET /download/{id}/{hash}/{filename} → ZIP containing XML
```

The Kursliste XML (~35 MB) can also be converted to SQLite for faster lookups.

### Key Data Points from Kursliste

| Data | Usage |
|------|-------|
| Year-end price per Valor/ISIN | `taxValue/@unitPrice` and `@value` |
| Year-end exchange rate per currency | `taxValue/@exchangeRate` |
| DA-1 rate per country + security group | `payment/@lumpSumTaxCreditPercent` |
| Sign codes | `payment/@sign` (identifies dividend type) |
| Dividend records | Cross-reference with broker data |

---

## Relevant Zürich Tax Forms

| Form | Name | Purpose |
|------|------|---------|
| 300 | Steuererklärung | Main tax declaration |
| **340** | Wertschriften- und Guthabenverzeichnis | Securities inventory — **auto-populated by e-Steuerauszug** |
| 342 | Wertschriftenverzeichnis Beiblatt | Securities supplement |
| 345 | Qualifizierte Beteiligungen im Privatvermögen | Qualified participations |
| 355 | Schuldenverzeichnis | Debt register |
| **DA-1** | Antrag auf Anrechnung ausländischer Quellensteuer | Foreign withholding tax credit (integrated in ZHprivateTax) |

---

## PHP Architecture

### Dependencies (Composer)

| Package | Purpose |
|---------|---------|
| `phpoffice/phpspreadsheet` | XLSX file reading |
| `tecnickcom/tcpdf` or `setasign/fpdi` + `setasign/fpdf` | PDF generation |
| A PDF417 barcode library (e.g. `bigperson/php-barcode` or custom) | PDF417 Macro barcode encoding |
| `laminas/laminas-xml` or `ext-dom` | XML generation and XSD validation |
| `ext-zlib` | zlib compression for barcode payload |
| `ext-gd` or `Imagick` | Barcode image rendering |

### Module Structure

```
src/
├── Command/                    CLI entry points
│   └── GenerateCommand.php
│
├── Importer/                   Broker-specific XLSX parsers
│   ├── ImporterInterface.php   Common interface
│   ├── IbkrImporter.php        Interactive Brokers
│   ├── SwissquoteImporter.php  Swissquote
│   ├── DegiroImporter.php      Degiro
│   └── SchwabImporter.php      Charles Schwab
│
├── Model/                      Data models mapping to eCH-0196
│   ├── TaxStatement.php        Root model with totals
│   ├── Institution.php
│   ├── Client.php
│   ├── BankAccount.php
│   ├── Security.php            Position with taxValue, payments, stocks
│   ├── SecurityTaxValue.php    Year-end valuation
│   ├── SecurityPayment.php     Dividend/distribution
│   ├── SecurityStock.php       Buy/sell transaction
│   ├── Depot.php
│   ├── Expense.php
│   └── Enums/                  SecurityCategory, SecurityType, QuotationType, etc.
│
├── Kursliste/                  ICTax Kursliste integration
│   ├── KurslisteDownloader.php API client to download Kursliste
│   ├── KurslisteParser.php     Parse Kursliste XML
│   └── KurslisteAccessor.php   Lookup prices, rates, DA-1 rates
│
├── Xml/                        eCH-0196 XML generation
│   ├── XmlGenerator.php        Model → XML serialization
│   └── XmlValidator.php        XSD validation
│
├── Pdf/                        PDF rendering with barcodes
│   ├── PdfGenerator.php        Orchestrates full PDF creation
│   ├── BarcodeEncoder.php      XML → zlib → chunk → PDF417 Macro encoding
│   ├── Code128Generator.php    1D page identification barcodes
│   └── SummaryRenderer.php     Human-readable summary pages
│
├── Calculator/                 Tax value computation
│   ├── TaxValueCalculator.php  Enrich positions with Kursliste prices
│   ├── ExchangeRateProvider.php Currency conversion
│   ├── WithholdingCalculator.php Withholding tax computation
│   └── TotalCalculator.php     Sum all totals for statement
│
└── Config/
    └── AppConfig.php           User configuration (tax period, canton, etc.)

schemas/
├── eCH-0196-2-2.xsd
├── eCH-0007-6-0.xsd
├── eCH-0008-3-0.xsd
├── eCH-0010-7-0.xsd
└── eCH-0097-4-0.xsd

tests/
├── Importer/
├── Xml/
├── Pdf/
└── fixtures/                   Sample XLSX files, expected XML output
```

### Processing Flow

```php
// 1. Parse broker XLSX
$importer = ImporterFactory::create($brokerType);
$portfolio = $importer->import($xlsxPath);

// 2. Enrich with Kursliste data
$kursliste = new KurslisteAccessor($kurslisteXmlPath, $taxYear);
$calculator = new TaxValueCalculator($kursliste);
$calculator->enrich($portfolio);

// 3. Compute totals
$totalCalculator = new TotalCalculator();
$statement = $totalCalculator->compute($portfolio, $config);

// 4. Generate eCH-0196 XML
$xmlGenerator = new XmlGenerator();
$xml = $xmlGenerator->generate($statement);
$xmlValidator = new XmlValidator('schemas/eCH-0196-2-2.xsd');
$xmlValidator->validate($xml);

// 5. Generate PDF with barcodes
$pdfGenerator = new PdfGenerator();
$pdfGenerator->generate($statement, $xml, $outputPath);
```

---

## Key Business Rules

### Withholding Tax

- **Swiss securities (grossRevenueA)**: 35% Verrechnungssteuer is reclaimable → `withHoldingTaxClaim = grossRevenueA * 0.35`
- **US securities**: Treaty rate is 15% → `additionalWithHoldingTaxUSA = grossDividend * 0.15`
- **Other foreign**: DA-1 lump-sum credit based on country and security type from Kursliste

### Currency Conversion

All values in the XML are in CHF. Foreign currency amounts must be converted using the ICTax Kursliste exchange rates:
- Dividends: use daily or monthly rate for the payment date
- Year-end values: use year-end rate for Dec 31

### Rounding (DIN 1333)

Per eCH-0196: totals use 3 decimal places if < 100, otherwise 2 decimal places. Individual values remain unrounded.

---

## Existing Reference Implementations

| Project | Language | URL |
|---------|----------|-----|
| opensteuerauszug | Python | https://github.com/vroonhof/opensteuerauszug |
| ibkr-to-etax | C# / .NET | https://github.com/aurelschwitter/ibkr-to-etax |
| open-ech-taxstatement | Java | https://github.com/BrunoEberhard/open-ech-taxstatement |

### Key Learnings from Reference Projects

1. **PDF417 encoding requires forked/patched libraries** — standard PDF417 libraries often don't support Macro PDF417 (Structured Append) correctly
2. **All barcodes must be exactly 35 rows** — the last chunk must be null-padded to maintain consistent dimensions
3. **ibkr-to-etax notes that PDF barcode import into ZH tax is experimental** — XML direct upload is more reliable as a fallback
4. **The XML payload uses BYTE compaction mode** (not text) because the zlib-compressed data is binary
5. **Print scaling compensation** (÷0.97) is necessary because printers typically scale to 97%

---

## References

- [eCH-0196 v2.2.0 Standard](https://www.ech.ch/de/ech/ech-0196/2.2.0)
- [eCH-0196 Technical Guide (PDF)](https://www.ech.ch/sites/default/files/dosvers/beilagen/BEIL1_d_DEF_2022-06-07_eCH-0196_V2.2.0_Technische%20Wegleitung.pdf)
- [eCH-0196 Barcode Guide (PDF)](https://www.ech.ch/sites/default/files/dosvers/beilagen/BEIL2_d_DEF_2022-06-07_eCH-0196_V2.0.0_Barcode%20Generierung%20-%20Technische%20Wegleitung.pdf)
- [eCH-0270 Barcode Standard](https://www.ech.ch/de/ech/ech-0270/1.0.0)
- [ICTax Security Database](https://www.ictax.admin.ch/extern/en.html)
- [ZHprivateTax Application](https://zhp.services.zh.ch/app/ZHprivateTax/)
- [Kanton Zürich — Wertschriften & Verrechnungssteuer](https://www.zh.ch/de/steuern-finanzen/steuern/steuern-natuerliche-personen/wertschriften-verrechnungssteuer.html)