<?php

namespace App\Modules\Deduplication\Application\Listeners;

use App\Modules\Deduplication\Application\ScoreListingCandidates;
use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Shared\Queue\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Runs cross-source blocking and candidate scoring on the `deduplicate` queue
 * after a listing receives its initial cluster or its snapshot changes.
 * Tolerates duplicate delivery and never blocks ingestion.
 */
final class ScoreCandidatesForListing implements ShouldQueue
{
    public string $queue = QueueName::Deduplicate->value;

    public int $tries = 3;

    public function __construct(
        private readonly ScoreListingCandidates $scorer,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 180];
    }

    public function handle(ListingClustered|ListingSnapshotChanged $event): void
    {
        if ($event instanceof ListingClustered && $event->previousClusterId !== null) {
            return;
        }

        $this->scorer->forListing($event->listingId);
    }
}
