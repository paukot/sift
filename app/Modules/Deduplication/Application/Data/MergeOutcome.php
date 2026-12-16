<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class MergeOutcome
{
    /**
     * @param  list<string>  $movedListingIds
     */
    public function __construct(
        public string $survivorClusterId,
        public string $absorbedClusterId,
        public array $movedListingIds,
        public bool $merged,
    ) {}
}
