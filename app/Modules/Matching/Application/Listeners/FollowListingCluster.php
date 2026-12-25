<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Matching\Application\Contracts\EvaluationRepository;
use App\Modules\Matching\Application\ProjectFeed;

/**
 * Points the stored evaluations of a listing at the cluster it just joined, so
 * a feed can group evaluations by vacancy, then rebuilds the cluster's feed
 * rows so evaluations made before the cluster existed show up. Only the
 * cluster pointer of an evaluation changes.
 */
final readonly class FollowListingCluster
{
    public function __construct(
        private EvaluationRepository $evaluations,
        private ProjectFeed $project,
    ) {}

    public function handle(ListingClustered $event): void
    {
        $this->evaluations->assignCluster($event->listingId, $event->clusterId);
        // A listing that moved between clusters (a merge or a split) was announced where it came from.
        $this->project->forCluster($event->clusterId, notify: $event->previousClusterId === null);

        if ($event->previousClusterId !== null && $event->previousClusterId !== $event->clusterId) {
            $this->project->forCluster($event->previousClusterId, notify: false);
        }
    }
}
