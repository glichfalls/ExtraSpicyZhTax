<?php

declare(strict_types=1);

namespace App\Model;

class Institution
{
    public function __construct(
        public string $name,
        public ?string $uidCategory = null,
        public ?string $uidNumber = null,
        public ?string $lei = null,
    ) {}
}
