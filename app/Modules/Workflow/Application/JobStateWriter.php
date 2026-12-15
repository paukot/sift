<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Matching\Application\Contracts\FeedWorkflowStatusWriter;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStateChange;
use Illuminate\Support\Str;

/**
 * Stores a status change: the new state, its timeline event and the status
 * mirrored into the feed. The three are written together, so callers run it
 * inside the transaction in which they locked the state.
 */
final readonly class JobStateWriter
{
    public const MAX_REASON_LENGTH = 500;

    public function __construct(
        private JobStateRepository $states,
        private FeedWorkflowStatusWriter $feed,
    ) {}

    public function __invoke(JobState $before, JobState $after, ChangeOrigin $origin, ?string $reason): void
    {
        $this->states->save($after);
        $this->states->record(new JobStateChange(
            id: (string) Str::uuid7(),
            userId: $after->userId,
            clusterId: $after->clusterId,
            from: $before->status,
            to: $after->status,
            origin: $origin,
            reason: $reason,
            occurredAt: $after->updatedAt,
        ));
        $this->feed->setStatus($after->userId, $after->clusterId, $after->status->value);
    }

    /**
     * @throws WorkflowRejected
     */
    public static function reason(?string $reason): ?string
    {
        $reason = $reason === null ? null : trim($reason);

        if ($reason === null || $reason === '') {
            return null;
        }

        if (mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            throw new WorkflowRejected('A reason can be at most '.self::MAX_REASON_LENGTH.' characters.');
        }

        return $reason;
    }
}
