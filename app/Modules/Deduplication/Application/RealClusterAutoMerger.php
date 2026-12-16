<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterAutoMerger;
use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Workflow\Application\Contracts\ClusterWorkflowReconciler;
use DateTimeImmutable;

/**
 * Resolves the two listings' clusters and delegates automatic or SAME-override
 * merges to MergeClusters. An automatic merge never brings together two
 * listings that were marked different, even through a third listing.
 */
final readonly class RealClusterAutoMerger implements ClusterAutoMerger
{
    public function __construct(
        private ClusterRepository $clusters,
        private MergeClusters $mergeClusters,
        private ClusterWorkflowReconciler $workflowReconciler,
        private DedupOverrideRepository $overrides,
    ) {}

    public function mergeListings(
        string $firstListingId,
        string $secondListingId,
        MergeOrigin $origin,
        string $reason,
        ?int $score = null,
        array $evidence = [],
        ?string $candidateId = null,
    ): bool {
        $clusterA = $this->clusters->clusterIdOfListing($firstListingId);
        $clusterB = $this->clusters->clusterIdOfListing($secondListingId);

        if ($clusterA === null || $clusterB === null || $clusterA === $clusterB) {
            return false;
        }

        $summaryA = $this->clusters->find($clusterA);
        $summaryB = $this->clusters->find($clusterB);

        if ($summaryA === null || $summaryB === null) {
            return false;
        }

        if ($summaryA->mergedIntoClusterId !== null || $summaryB->mergedIntoClusterId !== null) {
            return false;
        }

        if ($origin === MergeOrigin::Automatic && $this->holdsSeparatedPair($clusterA, $clusterB)) {
            return false;
        }

        $preferred = $this->workflowReconciler->preferredSurvivor($clusterA, $clusterB);

        if ($preferred !== null) {
            [$survivor, $absorbed] = $preferred === $clusterA ? [$clusterA, $clusterB] : [$clusterB, $clusterA];
        } else {
            $membersA = count($this->clusters->memberListingIds($clusterA));
            $membersB = count($this->clusters->memberListingIds($clusterB));

            [$survivor, $absorbed] = $this->chooseSurvivor($clusterA, $membersA, $summaryA->firstSeenAt, $clusterB, $membersB, $summaryB->firstSeenAt);
        }

        try {
            $outcome = ($this->mergeClusters)(
                survivorClusterId: $survivor,
                absorbedClusterId: $absorbed,
                origin: $origin,
                reason: $reason,
                score: $score,
                evidence: $evidence,
                candidateId: $candidateId,
                expectedPair: ListingPair::of($firstListingId, $secondListingId),
            );
        } catch (DeduplicationRejected $rejected) {
            if ($origin !== MergeOrigin::Automatic) {
                throw $rejected;
            }

            // One pair the automation cannot merge (for example over the tag cap) must not stop a scan.
            report($rejected);

            return false;
        }

        return $outcome->merged;
    }

    private function holdsSeparatedPair(string $clusterA, string $clusterB): bool
    {
        $others = $this->clusters->memberListingIds($clusterB);

        foreach ($this->clusters->memberListingIds($clusterA) as $listingId) {
            foreach ($this->overrides->activeForListing($listingId) as $override) {
                if ($override->kind === OverrideKind::Different && in_array($override->pair->other($listingId), $others, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function chooseSurvivor(
        string $clusterA,
        int $membersA,
        DateTimeImmutable $firstSeenA,
        string $clusterB,
        int $membersB,
        DateTimeImmutable $firstSeenB,
    ): array {
        if ($membersA !== $membersB) {
            return $membersA > $membersB ? [$clusterA, $clusterB] : [$clusterB, $clusterA];
        }

        if ($firstSeenA != $firstSeenB) {
            return $firstSeenA < $firstSeenB ? [$clusterA, $clusterB] : [$clusterB, $clusterA];
        }

        return strcmp($clusterA, $clusterB) <= 0 ? [$clusterA, $clusterB] : [$clusterB, $clusterA];
    }
}
