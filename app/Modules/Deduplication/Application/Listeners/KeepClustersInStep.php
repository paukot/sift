<?php

namespace App\Modules\Deduplication\Application\Listeners;

use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Listings\Domain\ListingDiscovered;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Shared\Queue\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Keeps clusters in step with listings, on the `deduplicate` queue: a new
 * listing gets its cluster, and any change to a listing (new content, a
 * lifecycle move) refreshes the cluster it belongs to. A listing that somehow
 * has no cluster yet gets one here, so a missed event heals on the next one.
 * Everything it does is idempotent, so a duplicate delivery changes nothing.
 */
final class KeepClustersInStep implements ShouldQueue
{
    public string $queue = QueueName::Deduplicate->value;

    public int $tries = 3;

    public function __construct(
        private readonly AssignListingToCluster $assign,
        private readonly SyncClusterActivity $sync,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 180];
    }

    public function handle(ListingDiscovered|ListingSnapshotChanged|ListingLifecycleChanged $event): void
    {
        $assignment = ($this->assign)($event->listingId);

        if ($assignment !== null && ! $assignment->created) {
            ($this->sync)($assignment->clusterId);
        }
    }
}
