<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Matching\Application\Contracts\FeedWorkflowStatusWriter;
use App\Modules\Workflow\Application\Contracts\ClusterWorkflowReconciler;
use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Contracts\KeptAdRepository;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStateChange;
use App\Modules\Workflow\Domain\JobStatus;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Reconciles every user's private workflow when an absorbed cluster merges into
 * a survivor (decision D2):
 * - 10-tag cap is checked over the union before any mutation so a breach
 *   rejects the merge atomically.
 * - Notes and unique tags move to the survivor.
 * - Survivor keeps its status when present; otherwise adopts the absorbed
 *   status. One exception: an application on the absorbed vacancy wins over a
 *   survivor the user has not applied to, so "applied" is never lost. Whenever absorbed had state, an immutable `merge` timeline event is
 *   recorded on the survivor and absorbed's own events stay untouched on the
 *   absorbed cluster (visible through merge lineage).
 * - Earliest follow-up date wins.
 * - The CV sent and the kept copy of the ad come along unless the survivor has
 *   its own.
 */
final readonly class ReconcileWorkflowOnClusterMerge implements ClusterWorkflowReconciler
{
    public function __construct(
        private JobStateRepository $states,
        private JobNoteRepository $notes,
        private JobTagRepository $tags,
        private KeptAdRepository $keptAds,
        private FeedWorkflowStatusWriter $feed,
    ) {}

    public function preferredSurvivor(string $clusterA, string $clusterB): ?string
    {
        return $this->states->preferredSurvivorBetween($clusterA, $clusterB);
    }

    public function reconcile(string $survivorClusterId, string $absorbedClusterId, DateTimeImmutable $at): void
    {
        $userIds = $this->states->usersTouchingClusters([$survivorClusterId, $absorbedClusterId]);

        if ($userIds === []) {
            return;
        }

        // Validate the 10-tag cap across every touching user before any write.
        foreach ($userIds as $userId) {
            $survivorTags = $this->tags->ofCluster($userId, $survivorClusterId);
            $absorbedTags = $this->tags->ofCluster($userId, $absorbedClusterId);
            $unionIds = [];

            foreach ($survivorTags as $tag) {
                $unionIds[$tag->id] = true;
            }

            foreach ($absorbedTags as $tag) {
                $unionIds[$tag->id] = true;
            }

            if (count($unionIds) > TagJob::MAX_TAGS_PER_VACANCY) {
                throw new WorkflowRejected(sprintf(
                    'Cannot merge vacancies: combined tags (%d) exceed the limit of %d per vacancy.',
                    count($unionIds),
                    TagJob::MAX_TAGS_PER_VACANCY,
                ));
            }
        }

        foreach ($userIds as $userId) {
            $this->notes->moveCluster($userId, $absorbedClusterId, $survivorClusterId);
            $this->tags->moveCluster($userId, $absorbedClusterId, $survivorClusterId);
            $this->keptAds->moveCluster($userId, $absorbedClusterId, $survivorClusterId);
            $this->reconcileUserState($userId, $survivorClusterId, $absorbedClusterId, $at);
        }
    }

    private function reconcileUserState(
        string $userId,
        string $survivorClusterId,
        string $absorbedClusterId,
        DateTimeImmutable $at,
    ): void {
        $survivor = $this->states->lock($userId, $survivorClusterId);
        $absorbed = $this->states->lock($userId, $absorbedClusterId);

        if ($absorbed === null) {
            return;
        }

        if ($survivor === null) {
            $moved = new JobState(
                id: (string) Str::uuid7(),
                userId: $userId,
                clusterId: $survivorClusterId,
                status: $absorbed->status,
                appliedListingId: $absorbed->appliedListingId,
                savedAt: $absorbed->savedAt,
                appliedAt: $absorbed->appliedAt,
                dismissedAt: $absorbed->dismissedAt,
                archivedAt: $absorbed->archivedAt,
                followUpOn: $absorbed->followUpOn,
                nextAction: $absorbed->nextAction,
                createdAt: $absorbed->createdAt,
                updatedAt: $at,
                cvId: $absorbed->cvId,
            );

            $this->states->insertState($moved);
            $this->states->deleteState($userId, $absorbedClusterId);
            $this->states->record(new JobStateChange(
                id: (string) Str::uuid7(),
                userId: $userId,
                clusterId: $survivorClusterId,
                from: JobStatus::New,
                to: $moved->status,
                origin: ChangeOrigin::Merge,
                reason: sprintf('Merged from vacancy %s (carried %s status).', $absorbedClusterId, $absorbed->status->value),
                occurredAt: $at,
            ));
            $this->feed->setStatus($userId, $survivorClusterId, $moved->status->value);

            return;
        }

        [$followUpOn, $nextAction] = $this->earliestFollowUp($survivor, $absorbed);

        $status = $absorbed->status->isApplicationStage() && ! $survivor->status->isApplicationStage()
            ? $absorbed->status
            : $survivor->status;

        $merged = new JobState(
            id: $survivor->id,
            userId: $survivor->userId,
            clusterId: $survivor->clusterId,
            status: $status,
            appliedListingId: $survivor->appliedListingId ?? $absorbed->appliedListingId,
            savedAt: $this->earliestTime($survivor->savedAt, $absorbed->savedAt),
            appliedAt: $this->earliestTime($survivor->appliedAt, $absorbed->appliedAt),
            dismissedAt: $survivor->dismissedAt ?? $absorbed->dismissedAt,
            archivedAt: $survivor->archivedAt ?? $absorbed->archivedAt,
            followUpOn: $followUpOn,
            nextAction: $nextAction,
            createdAt: min($survivor->createdAt, $absorbed->createdAt),
            updatedAt: $at,
            cvId: $survivor->cvId ?? $absorbed->cvId,
        );

        $this->states->save($merged);
        $this->states->deleteState($userId, $absorbedClusterId);
        $this->states->record(new JobStateChange(
            id: (string) Str::uuid7(),
            userId: $userId,
            clusterId: $survivorClusterId,
            from: $absorbed->status,
            to: $status,
            origin: ChangeOrigin::Merge,
            reason: sprintf(
                'Merged from vacancy %s (was %s; kept %s).',
                $absorbedClusterId,
                $absorbed->status->value,
                $status->value,
            ),
            occurredAt: $at,
        ));
        $this->feed->setStatus($userId, $survivorClusterId, $status->value);
    }

    /**
     * @return array{0: ?DateTimeImmutable, 1: ?string}
     */
    private function earliestFollowUp(JobState $survivor, JobState $absorbed): array
    {
        if ($absorbed->followUpOn === null) {
            return [$survivor->followUpOn, $survivor->nextAction];
        }

        if ($survivor->followUpOn === null) {
            return [$absorbed->followUpOn, $absorbed->nextAction ?? $survivor->nextAction];
        }

        if ($absorbed->followUpOn < $survivor->followUpOn) {
            return [$absorbed->followUpOn, $absorbed->nextAction ?? $survivor->nextAction];
        }

        return [$survivor->followUpOn, $survivor->nextAction ?? $absorbed->nextAction];
    }

    private function earliestTime(?DateTimeImmutable $a, ?DateTimeImmutable $b): ?DateTimeImmutable
    {
        if ($a === null) {
            return $b;
        }

        if ($b === null) {
            return $a;
        }

        return $a < $b ? $a : $b;
    }
}
