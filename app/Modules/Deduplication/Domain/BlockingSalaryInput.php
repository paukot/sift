<?php

namespace App\Modules\Deduplication\Domain;

final readonly class BlockingSalaryInput
{
    public function __construct(
        public string $currency,
        public string $period,
        public string $taxBasis,
        public ?int $minMinor,
        public ?int $maxMinor,
    ) {}
}
