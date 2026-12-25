<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\AgedEvaluationReader;
use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Modules\Matching\Application\Contracts\FeedProjectionRepository;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Domain\PresetEvaluator;
use App\Shared\Clock\Clock;

/**
 * Keeps the feed true as time passes, when no listing or preset changes:
 * - a listing that has just grown older than a freshness band or than its
 *   preset's maximum age is evaluated again, and only then, so evaluations do
 *   not pile up;
 * - a row whose expiry has passed is projected again, because its board may
 *   still be showing the listing.
 *
 * Growing older is not news, so none of this sends an alert.
 */
final readonly class AgeFeed
{
    public function __construct(
        private PresetRepository $presets,
        private AgedEvaluationReader $aged,
        private EvaluationScheduler $scheduler,
        private FeedProjectionRepository $feed,
        private ProjectFeed $project,
        private Clock $clock,
    ) {}

    /**
     * @return array{rescored: int, refreshed: int} evaluations queued and expired vacancies projected again
     */
    public function __invoke(): array
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $rescored = 0;

        foreach ($this->presets->activeVersions() as $version) {
            $limits = PresetEvaluator::FRESHNESS_LIMIT_DAYS;
            $maximum = $version->configuration->maxListingAgeDays;

            if ($maximum !== null) {
                $limits[] = $maximum;
            }

            $snapshotIds = $this->aged->snapshotsAgedPast($version->id, $limits, $now);

            foreach (array_chunk($snapshotIds, RecalculatePresetVersion::CHUNK_SIZE) as $chunk) {
                $this->scheduler->evaluateSnapshots($chunk, $version->id, $now, notify: false);
            }

            $rescored += count($snapshotIds);
        }

        $expired = $this->feed->clusterIdsExpiredBy($now);

        foreach ($expired as $clusterId) {
            $this->project->forCluster($clusterId, notify: false);
        }

        return ['rescored' => $rescored, 'refreshed' => count($expired)];
    }
}
