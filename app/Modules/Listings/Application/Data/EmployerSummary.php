<?php

namespace App\Modules\Listings\Application\Data;

final readonly class EmployerSummary
{
    public function __construct(
        public string $id,
        public string $canonicalName,
        public ?string $domain,
        public ?string $country,
        public ?bool $isAgency,
    ) {}
}
