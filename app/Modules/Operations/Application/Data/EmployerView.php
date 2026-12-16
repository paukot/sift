<?php

namespace App\Modules\Operations\Application\Data;

final readonly class EmployerView
{
    public function __construct(
        public string $id,
        public string $canonicalName,
        public ?string $domain,
        public ?string $country,
        public ?bool $isAgency,
        public ?string $blockId = null,
    ) {}
}
