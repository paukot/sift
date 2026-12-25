<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\InvalidJobTransition;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Moves one vacancy to another status for one user. The rules are the ones in
 * JobStatus: a status cannot be skipped back to, and dismissed or archived
 * vacancies leave only through a restore. A rejected move changes nothing,
 * including the lazily created state row.
 *
 * Moving to Applied may carry the date the application was sent (not in the
 * future) and the source listing it was sent through, which must be a current
 * member of the cluster.
 */
final readonly class TransitionJobState
{
    public function __construct(
        private ClusterRepository $clusters,
        private JobStateRepository $states,
        private JobStateWriter $write,
        private Clock $clock,
    ) {}

    /**
     * @param  string|null  $appliedOn  a Y-m-d date, only with a move to Applied
     * @param  string|null  $appliedListingId  only with a move to Applied
     * @return bool whether the move can be taken back with UndoLastMoves
     *
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, string $clusterId, string $status, ?string $reason = null, ?string $appliedOn = null, ?string $appliedListingId = null): bool
    {
        $target = JobStatus::tryFrom($status) ?? throw new WorkflowRejected("{$status} is not a status.");
        $reason = JobStateWriter::reason($reason);

        if ($this->clusters->find($clusterId) === null) {
            throw new WorkflowItemNotFound('That vacancy was not found.');
        }

        $now = $this->clock->now();
        $appliedAt = $this->appliedAt($target, $appliedOn, $now->toDateTimeImmutable());
        $listingId = $this->appliedListing($target, $clusterId, $appliedListingId);

        DB::transaction(function () use ($userId, $clusterId, $target, $reason, $appliedAt, $listingId, $now): void {
            $before = $this->states->lock($userId, $clusterId) ?? $this->states->create($userId, $clusterId, $now->toDateTimeImmutable());

            try {
                $after = $before->transitionedTo($target, $now->toDateTimeImmutable(), $appliedAt, $listingId);
            } catch (InvalidJobTransition $invalid) {
                throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
            }

            ($this->write)($before, $after, ChangeOrigin::Manual, $reason);
        });

        return $target->isUndoable();
    }

    private function appliedAt(JobStatus $target, ?string $appliedOn, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($appliedOn === null || $appliedOn === '') {
            return null;
        }

        if ($target !== JobStatus::Applied) {
            throw new WorkflowRejected('An application date only goes with a move to applied.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $appliedOn, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $appliedOn) {
            throw new WorkflowRejected('The application date is not a valid date.');
        }

        if ($date->format('Y-m-d') > $now->format('Y-m-d')) {
            throw new WorkflowRejected('The application date cannot be in the future.');
        }

        return $date;
    }

    private function appliedListing(JobStatus $target, string $clusterId, ?string $listingId): ?string
    {
        if ($listingId === null || $listingId === '') {
            return null;
        }

        if ($target !== JobStatus::Applied) {
            throw new WorkflowRejected('An application source only goes with a move to applied.');
        }

        if (! in_array($listingId, $this->clusters->memberListingIds($clusterId), true)) {
            throw new WorkflowRejected('That listing is not one of this vacancy\'s sources.');
        }

        return $listingId;
    }
}
