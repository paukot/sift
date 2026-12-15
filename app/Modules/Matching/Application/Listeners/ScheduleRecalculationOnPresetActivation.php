<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Modules\Matching\Domain\PresetVersionActivated;
use App\Shared\Clock\Clock;

/**
 * Queues the recalculation of the whole feed for a newly active preset version.
 */
final readonly class ScheduleRecalculationOnPresetActivation
{
    public function __construct(
        private EvaluationScheduler $scheduler,
        private Clock $clock,
    ) {}

    public function handle(PresetVersionActivated $event): void
    {
        $this->scheduler->recalculatePresetVersion($event->versionId, $this->clock->now()->toDateTimeImmutable());
    }
}
