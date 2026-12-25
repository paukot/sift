<?php

namespace App\Modules\Workflow\Domain;

use DateTimeImmutable;

/**
 * One user's private state of one vacancy (cluster). It is owned by the user
 * and the cluster, never by a source listing, so it survives a listing being
 * removed or a cluster being closed, and no source lifecycle change touches it.
 *
 * Instances are immutable: every change returns a new state, and a status
 * change is only possible through `transitionedTo`, `restoredTo` or
 * `undoneTo`, which enforce the rules in JobStatus.
 */
final readonly class JobState
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $clusterId,
        public JobStatus $status,
        public ?string $appliedListingId,
        public ?DateTimeImmutable $savedAt,
        public ?DateTimeImmutable $appliedAt,
        public ?DateTimeImmutable $dismissedAt,
        public ?DateTimeImmutable $archivedAt,
        public ?DateTimeImmutable $followUpOn,
        public ?string $nextAction,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $cvId = null,
    ) {}

    /**
     * Whether the user has applied to the vacancy: it is in an application stage, or an application date was
     * recorded before it moved on to a holding state such as archived.
     */
    public function hasApplied(): bool
    {
        return $this->appliedAt !== null || $this->status->isApplicationStage();
    }

    /**
     * A state for a vacancy the user has not touched yet.
     */
    public static function untouched(string $id, string $userId, string $clusterId, DateTimeImmutable $at): self
    {
        return new self($id, $userId, $clusterId, JobStatus::New, null, null, null, null, null, null, null, $at, $at);
    }

    /**
     * @param  DateTimeImmutable|null  $appliedAt  when the application was sent, for a move to Applied; the move's own time when omitted
     * @param  string|null  $appliedListingId  the source listing the user applied through, for a move to Applied
     * @param  string|null  $cvId  the CV it was sent with, for a move to Applied; the one already named stays when omitted
     *
     * @throws InvalidJobTransition
     */
    public function transitionedTo(JobStatus $target, DateTimeImmutable $at, ?DateTimeImmutable $appliedAt = null, ?string $appliedListingId = null, ?string $cvId = null): self
    {
        if (! $this->status->canMoveTo($target)) {
            throw InvalidJobTransition::between($this->status, $target);
        }

        $isApplication = $target === JobStatus::Applied;

        return new self(
            id: $this->id,
            userId: $this->userId,
            clusterId: $this->clusterId,
            status: $target,
            appliedListingId: $isApplication ? $appliedListingId : $this->appliedListingId,
            savedAt: $target === JobStatus::Saved ? ($this->savedAt ?? $at) : $this->savedAt,
            appliedAt: $isApplication ? ($appliedAt ?? $at) : $this->appliedAt,
            dismissedAt: $target === JobStatus::Dismissed ? $at : $this->dismissedAt,
            archivedAt: $target === JobStatus::Archived ? $at : $this->archivedAt,
            followUpOn: $this->followUpOn,
            nextAction: $this->nextAction,
            createdAt: $this->createdAt,
            updatedAt: $at,
            cvId: $isApplication ? ($cvId ?? $this->cvId) : $this->cvId,
        );
    }

    /**
     * Leaves a holding state for the status the vacancy had before it.
     *
     * @throws InvalidJobTransition
     */
    public function restoredTo(JobStatus $previous, DateTimeImmutable $at): self
    {
        if (! $this->status->isHolding()) {
            throw InvalidJobTransition::notRestorable($this->status);
        }

        if ($previous->isHolding()) {
            throw InvalidJobTransition::between($this->status, $previous);
        }

        return new self(
            id: $this->id,
            userId: $this->userId,
            clusterId: $this->clusterId,
            status: $previous,
            appliedListingId: $this->appliedListingId,
            savedAt: $this->savedAt,
            appliedAt: $this->appliedAt,
            dismissedAt: $this->status === JobStatus::Dismissed ? null : $this->dismissedAt,
            archivedAt: $this->status === JobStatus::Archived ? null : $this->archivedAt,
            followUpOn: $this->followUpOn,
            nextAction: $this->nextAction,
            createdAt: $this->createdAt,
            updatedAt: $at,
            cvId: $this->cvId,
        );
    }

    /**
     * Takes back the move into the current status, as if it had not been made.
     *
     * @throws InvalidJobTransition
     */
    public function undoneTo(JobStatus $previous, DateTimeImmutable $at): self
    {
        if (! $this->status->isUndoable()) {
            throw InvalidJobTransition::notUndoable($this->status);
        }

        return new self(
            id: $this->id,
            userId: $this->userId,
            clusterId: $this->clusterId,
            status: $previous,
            appliedListingId: $this->appliedListingId,
            savedAt: $this->status === JobStatus::Saved ? null : $this->savedAt,
            appliedAt: $this->appliedAt,
            dismissedAt: $this->status === JobStatus::Dismissed ? null : $this->dismissedAt,
            archivedAt: $this->status === JobStatus::Archived ? null : $this->archivedAt,
            followUpOn: $this->followUpOn,
            nextAction: $this->nextAction,
            createdAt: $this->createdAt,
            updatedAt: $at,
            cvId: $this->cvId,
        );
    }

    /**
     * Sets or clears the follow-up date and the next action.
     */
    public function withFollowUp(?DateTimeImmutable $on, ?string $nextAction, DateTimeImmutable $at): self
    {
        return new self(
            id: $this->id,
            userId: $this->userId,
            clusterId: $this->clusterId,
            status: $this->status,
            appliedListingId: $this->appliedListingId,
            savedAt: $this->savedAt,
            appliedAt: $this->appliedAt,
            dismissedAt: $this->dismissedAt,
            archivedAt: $this->archivedAt,
            followUpOn: $on,
            nextAction: $nextAction,
            createdAt: $this->createdAt,
            updatedAt: $at,
            cvId: $this->cvId,
        );
    }

    /**
     * Names the CV the application was sent with, or none.
     */
    public function withCv(?string $cvId, DateTimeImmutable $at): self
    {
        return new self(
            id: $this->id,
            userId: $this->userId,
            clusterId: $this->clusterId,
            status: $this->status,
            appliedListingId: $this->appliedListingId,
            savedAt: $this->savedAt,
            appliedAt: $this->appliedAt,
            dismissedAt: $this->dismissedAt,
            archivedAt: $this->archivedAt,
            followUpOn: $this->followUpOn,
            nextAction: $this->nextAction,
            createdAt: $this->createdAt,
            updatedAt: $at,
            cvId: $cvId,
        );
    }
}
