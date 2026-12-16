<?php

namespace App\Modules\Deduplication\Domain;

final readonly class BlockingConfig
{
    public function __construct(
        public int $publicationWindowDays = 14,
        public int $salaryBandWidthMinor = 200_000,
    ) {}
}
