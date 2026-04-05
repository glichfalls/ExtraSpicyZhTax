# ExtraSpicyZhTax

Generate eCH-0196 e-Steuerauszug PDFs from broker XLSX exports for direct import into ZHprivateTax.

Swiss banks provide e-Steuerauszug PDFs that auto-populate the Wertschriftenverzeichnis (Form 340) in cantonal tax software. Foreign brokers like Interactive Brokers, Degiro, or Schwab don't. This tool fills that gap — parse your broker's XLSX export, and out comes a standards-compliant PDF with embedded barcodes that ZHprivateTax can read.

## Requirements

- PHP 8.4+
- Composer
- Extensions: `dom`, `zlib`, `gd`

## Installation

```bash
composer install
```

## Usage

```bash
php bin/console app:generate path/to/export.xlsx \
    --broker=ibkr \
    --tax-year=2025 \
    --client-number=U1234567 \
    --kursliste=data/kursliste/kursliste_2025.xml \
    --output=data/output/steuerauszug.pdf
```

### Options

| Option | Description |
|--------|-------------|
| `--broker`, `-b` | Broker type: `ibkr`, `swissquote`, `degiro`, `schwab` |
| `--tax-year`, `-y` | Tax year (e.g. `2025`) |
| `--canton`, `-c` | Canton abbreviation (default: `ZH`) |
| `--output`, `-o` | Output PDF path |
| `--kursliste`, `-k` | Path to ICTax Kursliste XML |
| `--xml-only` | Output eCH-0196 XML instead of PDF |
| `--client-number` | Broker account/client number |
| `--first-name` | Taxpayer first name |
| `--last-name` | Taxpayer last name |

## How it works

1. **Parse** broker XLSX into a normalized portfolio model
2. **Enrich** positions with official year-end prices and exchange rates from the ICTax Kursliste
3. **Classify** income as Swiss (Rubrik A) or foreign (Rubrik B), compute withholding tax claims and DA-1 credits
4. **Generate** eCH-0196 v2.2.0 compliant XML, validated against the official XSD
5. **Encode** the XML into PDF417 Macro barcodes and render a PDF with human-readable summary pages

The resulting PDF can be uploaded directly into ZHprivateTax (or any cantonal tax software supporting e-Steuerauszug).

## TODO

### Importers
- [ ] Interactive Brokers (IBKR) XLSX importer
- [ ] Swissquote XLSX importer
- [ ] Degiro XLSX importer
- [ ] Charles Schwab XLSX importer

### Kursliste
- [ ] ICTax Kursliste XML downloader (API client)
- [ ] Kursliste parser (year-end prices, exchange rates, DA-1 rates)
- [ ] Security lookup by Valor/ISIN

### XML Generation
- [ ] eCH-0196 v2.2.0 XML serializer (Model → XML)
- [ ] XSD validation against `schemas/eCH-0196-2-2.xsd`

### PDF Generation
- [ ] PDF417 Macro barcode encoder (zlib compress → chunk → Structured Append)
- [ ] CODE128C page identification barcodes
- [ ] Human-readable summary pages (positions, dividends, totals)
- [ ] Barcode page layout (6 per page, landscape A4, rotated 90°)

### Calculators
- [ ] Tax value calculator (Kursliste prices + FX conversion to CHF)
- [ ] Withholding tax calculator (CH 35%, US treaty 15%, DA-1 lump-sum)
- [ ] Total calculator (aggregate all section totals)

### Testing
- [ ] Unit tests for each importer with sample XLSX fixtures
- [ ] XML output validation against XSD
- [ ] Round-trip test: generate PDF → decode barcodes → compare XML

## Documentation

See [DOCUMENTATION.md](DOCUMENTATION.md) for the full technical reference covering the eCH-0196 standard, XML schema, barcode encoding specs, and architecture details.

## License

Proprietary
