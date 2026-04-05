<?php

declare(strict_types=1);

namespace App\Model;

class Depot
{
    public string $depotNumber;
    /** @var Security[] */
    public array $securities = [];

    public function __construct(string $depotNumber)
    {
        $this->depotNumber = $depotNumber;
    }
}
