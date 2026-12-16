<?php

namespace App\Modules\Deduplication\Domain;

final readonly class SimilaritySalaryInput
{
    public function __construct(
        public string $currency,
        public string $period,
        public string $taxBasis,
        public ?string $contractTermId,
        public ?int $minMinor,
        public ?int $maxMinor,
    ) {}
}
