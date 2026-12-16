<?php

namespace App\Modules\Deduplication\Domain;

final readonly class SimilarityConfig
{
    public function __construct(
        public int $autoThreshold = 90,
        public int $reviewThreshold = 75,
        public int $publicationWindowDays = 14,
    ) {}
}
