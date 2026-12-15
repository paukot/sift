<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Sets, changes or clears the follow-up date and the next action of a
 * vacancy. Passing neither clears both. It is not a status change and records
 * no event.
 */
final readonly class ScheduleFollowUp
{
    public const MAX_ACTION_LENGTH = 200;

    public function __construct(
        private ClusterRepository $clusters,
        private JobStateRepository $states,
        private Clock $clock,
    ) {}

    /**
     * @param  string|null  $on  a Y-m-d date
     *
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, string $clusterId, ?string $on, ?string $nextAction): void
    {
        if ($this->clusters->find($clusterId) === null) {
            throw new WorkflowItemNotFound('That vacancy was not found.');
        }

        $date = $this->date($on);
        $action = $nextAction === null ? null : trim($nextAction);
        $action = $action === '' ? null : $action;

        if ($action !== null && mb_strlen($action) > self::MAX_ACTION_LENGTH) {
            throw new WorkflowRejected('The next action can be at most '.self::MAX_ACTION_LENGTH.' characters.');
        }

        $now = $this->clock->now()->toDateTimeImmutable();

        DB::transaction(function () use ($userId, $clusterId, $date, $action, $now): void {
            $state = $this->states->lock($userId, $clusterId);

            if ($state === null) {
                if ($date === null && $action === null) {
                    return;
                }

                $state = $this->states->create($userId, $clusterId, $now);
            }

            $this->states->save($state->withFollowUp($date, $action, $now));
        });
    }

    private function date(?string $on): ?DateTimeImmutable
    {
        if ($on === null || $on === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $on, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $on) {
            throw new WorkflowRejected('The follow-up date is not a valid date.');
        }

        return $date;
    }
}
