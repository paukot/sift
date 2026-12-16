<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Data\NewCluster;
use App\Modules\Deduplication\Application\Data\SplitOutcome;
use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterChangeReason;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Shared\Clock\Clock;
use DateTimeInterface;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Splits one listing out of a multi-member cluster into its own cluster,
 * preserving membership history and recording a DIFFERENT override against
 * every remaining member so automation never re-merges it.
 */
final readonly class SplitListing
{
    public function __construct(
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private SelectRepresentative $selectRepresentative,
        private RecordPairOverride $recordOverride,
        private Dispatcher $events,
        private Clock $clock,
    ) {}

    public function __invoke(
        string $listingId,
        string $userId,
        string $reason,
        ?string $expectedClusterId = null,
    ): SplitOutcome {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new DeduplicationRejected('A reason is required to split a listing from a cluster.');
        }

        $outcome = DB::transaction(function () use ($listingId, $userId, $trimmedReason, $expectedClusterId): SplitOutcome {
            $currentClusterId = $this->clusters->clusterIdOfListing($listingId);

            if ($currentClusterId === null) {
                throw new ClusterNotFound('The listing does not belong to any cluster.');
            }

            $locked = $this->clusters->lockMany([$currentClusterId]);
            $cluster = $locked[$currentClusterId] ?? null;

            if ($cluster === null) {
                throw new ClusterNotFound('The vacancy cluster was not found.');
            }

            $memberIds = $this->clusters->memberListingIds($currentClusterId);

            if ($expectedClusterId !== null && $currentClusterId !== $expectedClusterId) {
                if (count($memberIds) === 1 && $this->clusters->wasListingInCluster($listingId, $expectedClusterId)) {
                    return new SplitOutcome($expectedClusterId, $currentClusterId, $listingId, false);
                }

                throw new DeduplicationRejected('The listing is no longer a member of the specified cluster.');
            }

            if (count($memberIds) <= 1) {
                throw new DeduplicationRejected('Cannot split the only listing out of a cluster.');
            }

            $facts = $this->snapshots->currentForListings($memberIds);
            $splitFacts = $facts[$listingId] ?? null;

            if ($splitFacts === null) {
                throw new DeduplicationRejected('Cannot split a listing that has no current snapshot.');
            }

            $now = $this->clock->now()->toDateTimeImmutable();
            $newClusterId = (string) Str::uuid7();

            $this->clusters->moveListingToNewCluster($listingId, $currentClusterId, new NewCluster(
                clusterId: $newClusterId,
                listingId: $listingId,
                status: ClusterStatus::forMembers($splitFacts->lifecycleStatus->isLive()),
                firstSeenAt: $splitFacts->firstSeenAt,
                lastActiveAt: $splitFacts->lastSeenAt,
                decisionType: DecisionType::Manual,
                ruleVersion: DeduplicationVersions::MANUAL,
                evidence: [
                    'audit' => [
                        'origin' => 'split',
                        'reason' => $trimmedReason,
                        'user_id' => $userId,
                        'split_from_cluster_id' => $currentClusterId,
                        'split_at' => $now->format(DateTimeInterface::ATOM),
                    ],
                ],
                at: $now,
            ));

            $remainingFacts = array_filter(
                $facts,
                static fn (SnapshotFacts $snapshot): bool => $snapshot->listingId !== $listingId,
            );

            $anyLive = false;
            $firstSeen = $cluster->firstSeenAt;
            $lastActive = $cluster->lastActiveAt;

            if ($remainingFacts !== []) {
                $first = reset($remainingFacts);
                $firstSeen = $first->firstSeenAt;
                $lastActive = $first->lastSeenAt;

                foreach ($remainingFacts as $snapshot) {
                    $anyLive = $anyLive || $snapshot->lifecycleStatus->isLive();
                    $firstSeen = min($firstSeen, $snapshot->firstSeenAt);
                    $lastActive = max($lastActive, $snapshot->lastSeenAt);
                }
            }

            $representative = $remainingFacts === []
                ? $cluster->representativeListingId
                : ($this->selectRepresentative)($remainingFacts);

            $this->clusters->updateMergedState(
                clusterId: $currentClusterId,
                representativeListingId: $representative,
                status: ClusterStatus::forMembers($anyLive),
                firstSeenAt: $firstSeen,
                lastActiveAt: $lastActive,
                at: $now,
            );

            foreach ($memberIds as $otherListingId) {
                if ($otherListingId === $listingId) {
                    continue;
                }

                ($this->recordOverride)(
                    pair: ListingPair::of($listingId, $otherListingId),
                    kind: OverrideKind::Different,
                    userId: $userId,
                    reason: $trimmedReason,
                    priorEvidence: ['split_from_cluster_id' => $currentClusterId],
                );
            }

            return new SplitOutcome($currentClusterId, $newClusterId, $listingId, true);
        });

        if ($outcome->split) {
            DB::afterCommit(function () use ($outcome): void {
                $this->events->dispatch(new ListingClustered(
                    listingId: $outcome->listingId,
                    clusterId: $outcome->newClusterId,
                    previousClusterId: $outcome->originalClusterId,
                ));
                $this->events->dispatch(new ClusterChanged($outcome->originalClusterId, ClusterChangeReason::Split));
                $this->events->dispatch(new ClusterChanged($outcome->newClusterId, ClusterChangeReason::Created));
            });
        }

        return $outcome;
    }
}
