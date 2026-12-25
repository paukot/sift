<?php

namespace App\Modules\Matching\Application\Listeners;

use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterChangeReason;
use App\Modules\Matching\Application\ProjectFeed;
use App\Shared\Queue\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Rebuilds a cluster's feed rows when the cluster was created or its
 * representative, status or activity changed. Idempotent, on the `match` queue.
 * Merging vacancies says nothing new about them, so it alerts nobody.
 */
final class ProjectFeedOnClusterChange implements ShouldQueue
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

    public function handle(ClusterChanged $event): void
    {
        $this->project->forCluster($event->clusterId, notify: $event->reason !== ClusterChangeReason::Merged);
    }
}
