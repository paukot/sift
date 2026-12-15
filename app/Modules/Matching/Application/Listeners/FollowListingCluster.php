<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Matching\Application\Contracts\EvaluationRepository;

/**
 * Points the stored evaluations of a listing at the cluster it just joined, so
 * a feed can group evaluations by vacancy. Only the cluster pointer changes.
 */
final readonly class FollowListingCluster
{
    public function __construct(private EvaluationRepository $evaluations) {}

    public function handle(ListingClustered $event): void
    {
        $this->evaluations->assignCluster($event->listingId, $event->clusterId);
    }
}
