<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Shared\Clock\Clock;

/**
 * Queues the recalculation of every active preset version at one evaluation
 * time, for a deploy that changes the matcher, ranking or conversion version:
 * those versions are part of each evaluation's identity, so the new rows are
 * added next to the old ones and history stays as it was.
 */
final readonly class RecalculateActivePresets
{
    public function __construct(
        private PresetRepository $presets,
        private EvaluationScheduler $scheduler,
        private Clock $clock,
    ) {}

    /**
     * @return int the number of preset versions queued
     */
    public function __invoke(): int
    {
        $evaluatedAt = $this->clock->now()->toDateTimeImmutable();
        $versions = $this->presets->activeVersions();

        foreach ($versions as $version) {
            $this->scheduler->recalculatePresetVersion($version->id, $evaluatedAt);
        }

        return count($versions);
    }
}
