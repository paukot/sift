<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Data\ClusterAssignment;
use App\Modules\Deduplication\Application\Data\NewCluster;
use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterChangeReason;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes sure a source listing belongs to a cluster (docs/06, section 7). The
 * listing's identity is already exact (source and external id), so a listing
 * with no current membership becomes the first member of a cluster of its own,
 * with decision type `exact`. A listing that already has a cluster is left
 * alone: repeating the call changes nothing.
 *
 * Returns null when the listing has no current snapshot yet, because the
 * cluster needs its dates. Events are dispatched after commit.
 */
final readonly class AssignListingToCluster
{
    public function __construct(
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private Dispatcher $events,
        private Clock $clock,
    ) {}

    public function __invoke(string $listingId): ?ClusterAssignment
    {
        $existing = $this->clusters->clusterIdOfListing($listingId);

        if ($existing !== null) {
            return new ClusterAssignment($existing, false);
        }

        $facts = $this->snapshots->currentForListings([$listingId])[$listingId] ?? null;

        if ($facts === null) {
            return null;
        }

        $assignment = $this->clusters->createForListing(new NewCluster(
            clusterId: (string) Str::uuid7(),
            listingId: $listingId,
            status: ClusterStatus::forMembers($facts->lifecycleStatus->isLive()),
            firstSeenAt: $facts->firstSeenAt,
            lastActiveAt: $facts->lastSeenAt,
            decisionType: DecisionType::Exact,
            ruleVersion: DeduplicationVersions::EXACT,
            evidence: ['basis' => 'source_external_id'],
            at: $this->clock->now()->toDateTimeImmutable(),
        ));

        if ($assignment->created) {
            DB::afterCommit(function () use ($listingId, $assignment): void {
                $this->events->dispatch(new ListingClustered($listingId, $assignment->clusterId, null));
                $this->events->dispatch(new ClusterChanged($assignment->clusterId, ClusterChangeReason::Created));
            });
        }

        return $assignment;
    }
}
