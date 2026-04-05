<?php

declare(strict_types=1);

namespace App\Model;

class Client
{
    public function __construct(
        public string $clientNumber,
        public ?string $tin = null,
        public ?string $salutation = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
    ) {}
}
