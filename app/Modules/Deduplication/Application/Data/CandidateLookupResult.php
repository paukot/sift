<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class CandidateLookupResult
{
    /**
     * @param  list<string>  $candidateListingIds
     * @param  list<SkippedBlock>  $skippedBlocks
     */
    public function __construct(
        public array $candidateListingIds,
        public array $skippedBlocks,
    ) {}
}
