<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Matching\Domain\PresetVersionActivated;
use App\Shared\Queue\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * When a preset's active version changes, the rows built from its earlier
 * version are no longer current: rebuild them at once, so the feed never shows
 * a match of a version that is not active. The new version's own evaluations
 * add rows as the recalculation produces them.
 */
final class ProjectFeedOnPresetActivation implements ShouldQueue
{
    public string $queue = QueueName::Match->value;

    public int $tries = 3;

    public function __construct(private readonly ProjectFeed $project) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 180];
    }

    public function handle(PresetVersionActivated $event): void
    {
        $this->project->forPreset($event->presetId);
    }
}
