<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class DedupStatusData
{
    public function __construct(
        public int $clustersTotal,
        public int $clustersActive,
        public int $clustersMerged,
        public int $clustersMultiMember,
        public int $openReviewCandidates,
        public int $automaticCandidates,
        public int $decidedSame,
        public int $decidedDifferent,
        public int $skippedCandidates,
        public int $activeOverrides,
        public int $blockingKeys,
    ) {}
}
