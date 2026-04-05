<?php

declare(strict_types=1);

namespace App\Importer;

use App\Importer\Ibkr\IbkrImporter;

class ImporterFactory
{
    /** @var array<string, ImporterInterface> */
    private array $importers = [];

    public function __construct()
    {
        $this->register(new IbkrImporter());
    }

    public function create(string $brokerType): ImporterInterface
    {
        if (!isset($this->importers[$brokerType])) {
            $available = implode(', ', array_keys($this->importers));
            throw new \InvalidArgumentException("Unknown broker type '$brokerType'. Available: $available");
        }

        return $this->importers[$brokerType];
    }

    private function register(ImporterInterface $importer): void
    {
        $this->importers[$importer->supports()] = $importer;
    }
}
