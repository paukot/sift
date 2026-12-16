<?php

namespace App\Modules\Summaries\Application\Listeners;

use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;

/**
 * A replaced snapshot's summary no longer describes the listing.
 */
final readonly class InvalidateSummariesOnSnapshotChange
{
    public function __construct(private SummaryRepository $summaries) {}

    public function handle(ListingSnapshotChanged $event): void
    {
        $this->summaries->invalidateSnapshot($event->oldSnapshotId, 'snapshot_changed');
    }
}
