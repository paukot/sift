<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class ScoreCandidatesResult
{
    public function __construct(
        public int $indexedKeys,
        public int $candidatesChecked,
        public int $stored,
        public int $autoMerged,
        public int $skippedOverrides,
        public int $skippedSeparate,
        public int $skippedBlocks,
    ) {}
}
