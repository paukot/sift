<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Modules\Matching\Domain\PresetSettingsChanged;
use App\Shared\Clock\Clock;

/**
 * A preset that is switched back on has no evaluations for listings that
 * arrived while it was off, so its active version is run over every listing.
 */
final readonly class ScheduleRecalculationOnPresetSettingsChange
{
    public function __construct(
        private EvaluationScheduler $scheduler,
        private Clock $clock,
    ) {}

    public function handle(PresetSettingsChanged $event): void
    {
        if ($event->versionToEvaluate !== null) {
            $this->scheduler->recalculatePresetVersion($event->versionToEvaluate, $this->clock->now()->toDateTimeImmutable());
        }
    }
}
