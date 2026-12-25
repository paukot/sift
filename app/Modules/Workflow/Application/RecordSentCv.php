<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Says which CV an application to a vacancy of Sift was sent with, after it was
 * recorded. It is not a status change and records no event.
 */
final readonly class RecordSentCv
{
    public function __construct(
        private JobStateRepository $states,
        private ChooseSentCv $choose,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, string $clusterId, ?string $cvId): void
    {
        DB::transaction(function () use ($userId, $clusterId, $cvId): void {
            $state = $this->states->lock($userId, $clusterId);

            if ($state === null || ! $state->hasApplied()) {
                throw new WorkflowItemNotFound('You have not applied to that vacancy.');
            }

            $this->states->save($state->withCv(($this->choose)($userId, $cvId, $state->cvId), $this->clock->now()->toDateTimeImmutable()));
        });
    }
}
