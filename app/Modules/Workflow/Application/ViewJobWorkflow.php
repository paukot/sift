<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Contracts\KeptAdRepository;
use App\Modules\Workflow\Application\Data\JobWorkflowView;
use App\Modules\Workflow\Domain\JobStatus;

/**
 * Reads one user's private workflow of one vacancy, including immutable status
 * events inherited across merged clusters. A vacancy the user never touched
 * reads as `new` with no history, notes or tags.
 */
final readonly class ViewJobWorkflow
{
    public function __construct(
        private ClusterDirectory $clusters,
        private JobStateRepository $states,
        private JobNoteRepository $notes,
        private JobTagRepository $tags,
        private CvRepository $cvs,
        private KeptAdRepository $keptAds,
    ) {}

    public function __invoke(string $userId, string $clusterId): JobWorkflowView
    {
        $lineage = $this->clusters->lineageClusterIds($clusterId);

        if ($lineage === []) {
            $lineage = [$clusterId];
        }

        $state = $this->states->find($userId, $clusterId);
        $restoreTo = null;

        if ($state !== null && $state->status->isHolding()) {
            $previous = $this->states->statusBeforeLastEntryIntoForClusters($userId, $lineage, $state->status);
            $restoreTo = $previous === null || $previous->isHolding() ? JobStatus::New : $previous;
        }

        return new JobWorkflowView(
            state: $state,
            restoreTo: $restoreTo,
            history: $this->states->historyForClusters($userId, $lineage),
            notes: $this->notes->ofCluster($userId, $clusterId),
            tags: $this->tags->ofCluster($userId, $clusterId),
            knownTags: $this->tags->namesOfUser($userId),
            cv: $state?->cvId === null ? null : $this->cvs->find($userId, $state->cvId),
            keptAd: $state?->hasApplied() === true ? $this->keptAds->find($userId, $clusterId) : null,
        );
    }
}
