<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class DedupScanResult
{
    public function __construct(
        public int $listingsScanned,
        public int $candidatesStored,
        public int $autoMerged,
        public int $skippedBlocks,
    ) {}
}
