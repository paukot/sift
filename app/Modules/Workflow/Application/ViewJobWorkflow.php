<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Data\JobWorkflowView;
use App\Modules\Workflow\Domain\JobStatus;

/**
 * Reads one user's private workflow of one vacancy. A vacancy the user never
 * touched reads as `new` with no history, notes or tags.
 */
final readonly class ViewJobWorkflow
{
    public function __construct(
        private JobStateRepository $states,
        private JobNoteRepository $notes,
        private JobTagRepository $tags,
    ) {}

    public function __invoke(string $userId, string $clusterId): JobWorkflowView
    {
        $state = $this->states->find($userId, $clusterId);
        $restoreTo = null;

        if ($state !== null && $state->status->isHolding()) {
            $previous = $this->states->statusBeforeLastEntryInto($userId, $clusterId, $state->status);
            $restoreTo = $previous === null || $previous->isHolding() ? JobStatus::New : $previous;
        }

        return new JobWorkflowView(
            state: $state,
            restoreTo: $restoreTo,
            history: $this->states->history($userId, $clusterId),
            notes: $this->notes->ofCluster($userId, $clusterId),
            tags: $this->tags->ofCluster($userId, $clusterId),
            knownTags: $this->tags->namesOfUser($userId),
        );
    }
}
