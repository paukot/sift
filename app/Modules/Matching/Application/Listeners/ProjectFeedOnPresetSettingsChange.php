<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Matching\Domain\PresetSettingsChanged;
use App\Shared\Queue\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Rebuilds the rows of a preset that was enabled, disabled, archived or
 * re-prioritised, so the feed shows only what still counts.
 */
final class ProjectFeedOnPresetSettingsChange implements ShouldQueue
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

    public function handle(PresetSettingsChanged $event): void
    {
        $this->project->forPreset($event->presetId);
    }
}
