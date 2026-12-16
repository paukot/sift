<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\BlockingKeyRepository;
use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\DedupStatusData;
use App\Modules\Deduplication\Domain\DeduplicationVersions;

final readonly class ReadDedupStatus
{
    public function __construct(
        private ClusterRepository $clusters,
        private DedupCandidateRepository $candidates,
        private DedupOverrideRepository $overrides,
        private BlockingKeyRepository $keys,
    ) {}

    public function __invoke(): DedupStatusData
    {
        $clusterCounts = $this->clusters->clusterCounts();
        $candidateCounts = $this->candidates->counts();

        return new DedupStatusData(
            clustersTotal: $clusterCounts['total'],
            clustersActive: $clusterCounts['active'],
            clustersMerged: $clusterCounts['merged'],
            clustersMultiMember: $clusterCounts['multi_member'],
            openReviewCandidates: $candidateCounts['open_review'],
            automaticCandidates: $candidateCounts['automatic'],
            decidedSame: $candidateCounts['decided_same'],
            decidedDifferent: $candidateCounts['decided_different'],
            skippedCandidates: $candidateCounts['skipped'],
            activeOverrides: $this->overrides->activeCount(),
            blockingKeys: $this->keys->countForVersion(DeduplicationVersions::BLOCKING),
        );
    }
}
