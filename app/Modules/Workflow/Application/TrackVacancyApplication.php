<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Data\TrackedVacancyInput;
use App\Modules\Workflow\Domain\JobStatus;
use Illuminate\Support\Facades\DB;

/**
 * Records an application to a fetched vacancy from the applications page: it
 * is marked applied through the board and date given, moved on to a later stage
 * when the user is already further, and given its follow-up and first note. It
 * is one change: when any part is refused, nothing is stored. The form states
 * the follow-up, so an empty one means none.
 */
final readonly class TrackVacancyApplication
{
    public function __construct(
        private TransitionJobState $transition,
        private ScheduleFollowUp $followUp,
        private AddJobNote $notes,
    ) {}

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, TrackedVacancyInput $input): void
    {
        $stage = JobStatus::tryFrom($input->status);

        if ($stage === null || ! in_array($stage, JobStatus::applicationStages(), true)) {
            throw new WorkflowRejected('That is not a stage an application can be at.');
        }

        DB::transaction(function () use ($userId, $input, $stage): void {
            ($this->transition)($userId, $input->clusterId, JobStatus::Applied->value, null, $input->appliedOn, $input->appliedListingId, setsFollowUp: false, cvId: $input->cvId);

            if ($stage !== JobStatus::Applied) {
                ($this->transition)($userId, $input->clusterId, $stage->value);
            }

            if ($input->followUpOn !== null || $input->nextAction !== null) {
                ($this->followUp)($userId, $input->clusterId, $input->followUpOn, $input->nextAction);
            }

            if ($input->notes !== null && trim($input->notes) !== '') {
                ($this->notes)($userId, $input->clusterId, $input->notes);
            }
        });
    }
}
