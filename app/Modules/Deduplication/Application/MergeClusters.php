<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Data\MergeOutcome;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterChangeReason;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Workflow\Application\Contracts\ClusterWorkflowReconciler;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Shared\Clock\Clock;
use DateTimeInterface;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Merges an absorbed cluster into a surviving cluster inside one transaction:
 * locks both clusters in id order, moves current memberships without deleting
 * history, closes the absorbed cluster with lineage, re-selects the
 * representative, syncs status/dates, and announces changes after commit.
 */
final readonly class MergeClusters
{
    public function __construct(
        private ClusterRepository $clusters,
        private DedupCandidateRepository $candidates,
        private SnapshotFactsReader $snapshots,
        private SelectRepresentative $selectRepresentative,
        private ClusterWorkflowReconciler $workflowReconciler,
        private Dispatcher $events,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __invoke(
        string $survivorClusterId,
        string $absorbedClusterId,
        MergeOrigin $origin,
        string $reason,
        ?string $userId = null,
        ?int $score = null,
        array $evidence = [],
        ?string $candidateId = null,
        ?ListingPair $expectedPair = null,
    ): MergeOutcome {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new DeduplicationRejected('A reason is required to merge clusters.');
        }

        if ($survivorClusterId === $absorbedClusterId) {
            throw new DeduplicationRejected('Cannot merge a vacancy cluster with itself.');
        }

        $outcome = DB::transaction(function () use (
            $survivorClusterId,
            $absorbedClusterId,
            $origin,
            $trimmedReason,
            $userId,
            $score,
            $evidence,
            $candidateId,
            $expectedPair,
        ): MergeOutcome {
            $locked = $this->clusters->lockMany([$survivorClusterId, $absorbedClusterId]);
            $survivor = $locked[$survivorClusterId] ?? null;
            $absorbed = $locked[$absorbedClusterId] ?? null;

            if ($survivor === null || $absorbed === null) {
                throw new ClusterNotFound('One or both vacancy clusters were not found.');
            }

            if ($absorbed->mergedIntoClusterId === $survivorClusterId) {
                if ($candidateId !== null && $userId !== null) {
                    $candidate = $this->candidates->find($candidateId);

                    if ($candidate !== null && $candidate->userDecision === null) {
                        $this->candidates->markDecided($candidateId, CandidateUserDecision::Same, $userId, $this->clock->now()->toDateTimeImmutable());
                    }
                }

                return new MergeOutcome($survivorClusterId, $absorbedClusterId, [], false);
            }

            if ($absorbed->mergedIntoClusterId !== null) {
                throw new DeduplicationRejected('The absorbed cluster has already been merged into another vacancy.');
            }

            if ($survivor->mergedIntoClusterId !== null) {
                throw new DeduplicationRejected('The surviving cluster has already been merged into another vacancy.');
            }

            if ($candidateId !== null) {
                $candidate = $this->candidates->find($candidateId);

                if ($candidate === null) {
                    throw new DeduplicationRejected('The deduplication candidate was not found.');
                }

                if ($candidate->userDecision === CandidateUserDecision::Different) {
                    throw new DeduplicationRejected('This candidate pair was already marked different.');
                }
            }

            if ($expectedPair !== null) {
                $leftCluster = $this->clusters->clusterIdOfListing($expectedPair->leftListingId);
                $rightCluster = $this->clusters->clusterIdOfListing($expectedPair->rightListingId);
                $actual = [$leftCluster, $rightCluster];
                sort($actual);
                $expected = [$survivorClusterId, $absorbedClusterId];
                sort($expected);

                if ($actual !== $expected) {
                    throw new DeduplicationRejected('Candidate is stale: listing cluster membership changed since it was scored.');
                }
            }

            $now = $this->clock->now()->toDateTimeImmutable();
            $ruleVersion = $origin === MergeOrigin::Manual
                ? DeduplicationVersions::MANUAL
                : DeduplicationVersions::SIMILARITY;

            $auditEvidence = array_merge($evidence, [
                'audit' => [
                    'origin' => $origin->value,
                    'reason' => $trimmedReason,
                    'user_id' => $userId,
                    'merged_at' => $now->format(DateTimeInterface::ATOM),
                    'from_cluster_id' => $absorbedClusterId,
                    'candidate_id' => $candidateId,
                ],
            ]);

            $movedListingIds = $this->clusters->moveMembers(
                fromClusterId: $absorbedClusterId,
                toClusterId: $survivorClusterId,
                decisionType: $origin->toDecisionType(),
                ruleVersion: $ruleVersion,
                similarityScore: $score,
                evidence: $auditEvidence,
                at: $now,
            );

            $this->clusters->closeAsMerged($absorbedClusterId, $survivorClusterId, $now);

            $memberIds = $this->clusters->memberListingIds($survivorClusterId);
            $facts = $this->snapshots->currentForListings($memberIds);

            $anyLive = false;
            $firstSeen = min($survivor->firstSeenAt, $absorbed->firstSeenAt);
            $lastActive = max($survivor->lastActiveAt, $absorbed->lastActiveAt);

            foreach ($facts as $snapshot) {
                $anyLive = $anyLive || $snapshot->lifecycleStatus->isLive();
                $firstSeen = min($firstSeen, $snapshot->firstSeenAt);
                $lastActive = max($lastActive, $snapshot->lastSeenAt);
            }

            $representative = $facts === []
                ? $survivor->representativeListingId
                : ($this->selectRepresentative)($facts);

            $this->clusters->updateMergedState(
                clusterId: $survivorClusterId,
                representativeListingId: $representative,
                status: ClusterStatus::forMembers($anyLive),
                firstSeenAt: $firstSeen,
                lastActiveAt: $lastActive,
                at: $now,
            );

            try {
                $this->workflowReconciler->reconcile($survivorClusterId, $absorbedClusterId, $now);
            } catch (WorkflowRejected $rejected) {
                throw new DeduplicationRejected($rejected->getMessage(), previous: $rejected);
            }

            if ($userId !== null) {
                if ($candidateId !== null) {
                    $this->candidates->markDecided($candidateId, CandidateUserDecision::Same, $userId, $now);
                }

                if ($expectedPair !== null) {
                    $this->candidates->markOpenCandidatesForPair($expectedPair, CandidateUserDecision::Same, $userId, $now);
                }
            }

            return new MergeOutcome($survivorClusterId, $absorbedClusterId, $movedListingIds, true);
        });

        if ($outcome->merged) {
            DB::afterCommit(function () use ($outcome): void {
                foreach ($outcome->movedListingIds as $listingId) {
                    $this->events->dispatch(new ListingClustered(
                        listingId: $listingId,
                        clusterId: $outcome->survivorClusterId,
                        previousClusterId: $outcome->absorbedClusterId,
                    ));
                }

                $this->events->dispatch(new ClusterChanged($outcome->survivorClusterId, ClusterChangeReason::Merged));
                $this->events->dispatch(new ClusterChanged($outcome->absorbedClusterId, ClusterChangeReason::Merged));
            });
        }

        return $outcome;
    }
}
