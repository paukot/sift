<?php

namespace App\Modules\Operations\Application\Data;

final readonly class SalaryView
{
    public function __construct(
        public string $id,
        public ?string $contractLabel,
        public ?int $amountMinMinor,
        public ?int $amountMaxMinor,
        public string $currency,
        public string $period,
        public string $taxBasis,
        public bool $isExplicit,
    ) {}
}
