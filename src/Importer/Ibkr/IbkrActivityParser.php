<?php

declare(strict_types=1);

namespace App\Importer\Ibkr;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Parses IBKR Activity Statement files (XLSX or CSV).
 *
 * IBKR CSV format: each row is prefixed with "SectionName,RowType,..." where RowType is Header/Data/SubTotal/Total.
 * IBKR XLSX format: may be either multi-sheet (one section per sheet) or single-sheet (same as CSV layout).
 *
 * Returns associative arrays grouped by section name.
 */
class IbkrActivityParser
{
    /**
     * @return array<string, list<array<string, string>>> Sections keyed by name, each containing data rows as assoc arrays
     */
    public function parse(string $filePath): array
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if ($extension === 'csv') {
            return $this->parseCsv($filePath);
        }

        return $this->parseXlsx($filePath);
    }

    private function parseXlsx(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheetCount = $spreadsheet->getSheetCount();

        // Multi-sheet format: each sheet is a section
        if ($sheetCount > 1) {
            return $this->parseMultiSheet($spreadsheet);
        }

        // Single-sheet format: same layout as CSV (section-prefixed rows)
        return $this->parseSingleSheet($spreadsheet);
    }

    private function parseMultiSheet(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet): array
    {
        $sections = [];

        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $sheet = $spreadsheet->getSheetByName($sheetName);
            if ($sheet === null) {
                continue;
            }

            $rows = $sheet->toArray(null, true, true, false);
            if (count($rows) < 2) {
                continue;
            }

            $headers = array_map(fn($v) => trim((string) $v), $rows[0]);
            $dataRows = [];

            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $assoc = [];
                foreach ($headers as $colIdx => $header) {
                    if ($header !== '') {
                        $assoc[$header] = trim((string) ($row[$colIdx] ?? ''));
                    }
                }
                if ($this->isDataRow($assoc)) {
                    $dataRows[] = $assoc;
                }
            }

            if ($dataRows !== []) {
                $sections[$sheetName] = $dataRows;
            }
        }

        return $sections;
    }

    private function parseSingleSheet(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet): array
    {
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        return $this->parseSectionPrefixedRows($rows);
    }

    private function parseCsv(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new \RuntimeException("Cannot open file: $filePath");
        }

        $rows = [];
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $this->parseSectionPrefixedRows($rows);
    }

    /**
     * Parse rows where column 0 = section name, column 1 = row type (Header/Data/SubTotal/Total).
     */
    private function parseSectionPrefixedRows(array $rows): array
    {
        $sections = [];
        $headers = [];

        foreach ($rows as $row) {
            $sectionName = trim((string) ($row[0] ?? ''));
            $rowType = trim((string) ($row[1] ?? ''));

            if ($sectionName === '' || $rowType === '') {
                continue;
            }

            if ($rowType === 'Header') {
                $headers[$sectionName] = array_map(
                    fn($v) => trim((string) $v),
                    array_slice($row, 2),
                );
                continue;
            }

            if ($rowType !== 'Data') {
                continue;
            }

            if (!isset($headers[$sectionName])) {
                continue;
            }

            $dataValues = array_slice($row, 2);
            $assoc = [];
            foreach ($headers[$sectionName] as $colIdx => $header) {
                if ($header !== '') {
                    $assoc[$header] = trim((string) ($dataValues[$colIdx] ?? ''));
                }
            }

            $sections[$sectionName][] = $assoc;
        }

        return $sections;
    }

    private function isDataRow(array $row): bool
    {
        // Skip rows that are clearly totals or empty
        $values = array_filter($row, fn($v) => $v !== '');
        if (count($values) <= 1) {
            return false;
        }

        // Skip total rows (Currency = "Total" or contains "Total in")
        foreach ($row as $key => $value) {
            if (strtolower($key) === 'currency' && str_starts_with($value, 'Total')) {
                return false;
            }
        }

        return true;
    }
}
