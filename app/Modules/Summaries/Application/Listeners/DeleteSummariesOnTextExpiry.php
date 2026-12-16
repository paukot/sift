<?php

namespace App\Modules\Summaries\Application\Listeners;

use App\Modules\Listings\Domain\SnapshotTextExpired;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;

/**
 * Output derived from expired source text expires with it.
 */
final readonly class DeleteSummariesOnTextExpiry
{
    public function __construct(private SummaryRepository $summaries) {}

    public function handle(SnapshotTextExpired $event): void
    {
        $this->summaries->deleteForSnapshots($event->snapshotIds);
    }
}
