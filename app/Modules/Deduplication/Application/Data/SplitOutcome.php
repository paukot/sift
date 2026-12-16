<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class SplitOutcome
{
    public function __construct(
        public string $originalClusterId,
        public string $newClusterId,
        public string $listingId,
        public bool $split,
    ) {}
}
