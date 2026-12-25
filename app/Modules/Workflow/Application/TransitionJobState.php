<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Workflow\Application\Contracts\FollowUpSettings;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Data\MoveOutcome;
use App\Modules\Workflow\Domain\AutomaticFollowUp;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\InvalidJobTransition;
use App\Modules\Workflow\Domain\JobState;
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
 * member of the cluster. It also sets the follow-up the user asked for on their
 * account, unless the vacancy already has one, remembers the CV it was sent
 * with, and keeps the user a copy of the ad.
 */
final readonly class TransitionJobState
{
    public function __construct(
        private ClusterRepository $clusters,
        private JobStateRepository $states,
        private JobStateWriter $write,
        private FollowUpSettings $followUps,
        private ChooseSentCv $chooseCv,
        private KeepAd $keepAd,
        private Clock $clock,
    ) {}

    /**
     * @param  string|null  $appliedOn  a Y-m-d date, only with a move to Applied
     * @param  string|null  $appliedListingId  only with a move to Applied
     * @param  bool  $setsFollowUp  false when the caller sets the follow-up itself
     * @param  string|null  $cvId  one of the user's CVs, only with a move to Applied
     *
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, string $clusterId, string $status, ?string $reason = null, ?string $appliedOn = null, ?string $appliedListingId = null, bool $setsFollowUp = true, ?string $cvId = null): MoveOutcome
    {
        $target = JobStatus::tryFrom($status) ?? throw new WorkflowRejected("{$status} is not a status.");
        $reason = JobStateWriter::reason($reason);

        if ($this->clusters->find($clusterId) === null) {
            throw new WorkflowItemNotFound('That vacancy was not found.');
        }

        $now = $this->clock->now();
        $appliedAt = $this->appliedAt($target, $appliedOn, $now->toDateTimeImmutable());
        $listingId = $this->appliedListing($target, $clusterId, $appliedListingId);

        if ($cvId !== null && $target !== JobStatus::Applied) {
            throw new WorkflowRejected('A CV only goes with a move to applied.');
        }

        return DB::transaction(function () use ($userId, $clusterId, $target, $reason, $appliedAt, $listingId, $setsFollowUp, $cvId, $now): MoveOutcome {
            $before = $this->states->lock($userId, $clusterId) ?? $this->states->create($userId, $clusterId, $now->toDateTimeImmutable());

            try {
                $after = $before->transitionedTo($target, $now->toDateTimeImmutable(), $appliedAt, $listingId, ($this->chooseCv)($userId, $cvId, $before->cvId));
            } catch (InvalidJobTransition $invalid) {
                throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
            }

            $followUpOn = $setsFollowUp && $target === JobStatus::Applied && $after->followUpOn === null ? $this->followUpOn($after) : null;

            if ($followUpOn !== null) {
                $after = $after->withFollowUp($followUpOn, $after->nextAction, $after->updatedAt);
            }

            ($this->write)($before, $after, ChangeOrigin::Manual, $reason);

            if ($target === JobStatus::Applied) {
                ($this->keepAd)($userId, $clusterId, $listingId);
            }

            return new MoveOutcome($target->isUndoable(), $followUpOn);
        });
    }

    private function followUpOn(JobState $applied): ?DateTimeImmutable
    {
        $setting = $this->followUps->of($applied->userId);
        $today = $this->clock->now()->toDateTimeImmutable()->setTimezone($setting->timezone);

        return $setting->days === null ? null : AutomaticFollowUp::on($applied->appliedAt ?? $today, $today, $setting->days);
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
