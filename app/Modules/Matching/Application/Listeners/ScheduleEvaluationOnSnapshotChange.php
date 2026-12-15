<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Listings\Domain\ListingDiscovered;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Shared\Clock\Clock;

/**
 * Queues an evaluation against every active preset when a listing is
 * discovered or its content changed. The events are dispatched after the
 * ingestion transaction commits, so the snapshot is visible to the job.
 */
final readonly class ScheduleEvaluationOnSnapshotChange
{
    public function __construct(
        private EvaluationScheduler $scheduler,
        private Clock $clock,
    ) {}

    public function handle(ListingDiscovered|ListingSnapshotChanged $event): void
    {
        $snapshotId = $event instanceof ListingDiscovered ? $event->snapshotId : $event->newSnapshotId;

        $this->scheduler->evaluateSnapshots([$snapshotId], null, $this->clock->now()->toDateTimeImmutable());
    }
}
