<?php

declare(strict_types=1);

namespace App\Importer;

use App\Model\TaxStatement;

interface ImporterInterface
{
    /**
     * Parse a broker export file and return a TaxStatement model.
     */
    public function import(string $filePath, int $taxYear): TaxStatement;

    /**
     * Return the broker identifier (e.g. 'ibkr', 'swissquote').
     */
    public function supports(): string;
}
