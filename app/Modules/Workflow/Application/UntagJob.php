<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\JobTagRepository;

/**
 * Takes one of the user's tags off a vacancy. The tag itself stays available.
 */
final readonly class UntagJob
{
    public function __construct(private JobTagRepository $tags) {}

    /**
     * @throws WorkflowItemNotFound when the vacancy does not carry that tag of the user's
     */
    public function __invoke(string $userId, string $clusterId, string $tagId): void
    {
        if (! $this->tags->detach($userId, $clusterId, $tagId)) {
            throw new WorkflowItemNotFound('That tag is not on this vacancy.');
        }
    }
}
