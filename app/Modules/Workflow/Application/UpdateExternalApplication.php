<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Data\ExternalApplicationInput;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\ExternalApplicationDetails;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Shared\Clock\Clock;
use Closure;

/**
 * Changes a hand-entered application: everything about it, or only its stage or
 * its follow-up.
 */
final readonly class UpdateExternalApplication
{
    public function __construct(
        private ExternalApplicationRepository $applications,
        private ChooseSentCv $chooseCv,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, string $id, ExternalApplicationInput $input): void
    {
        $application = $this->application($userId, $id);
        $now = $this->clock->now()->toDateTimeImmutable();

        try {
            $details = ExternalApplicationDetails::from(
                $input->company, $input->title, $input->url, $input->appliedOn, $input->status,
                $input->channel, $input->followUpOn, $input->nextAction, $input->notes, $now, $input->cvId,
            );
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }

        ($this->chooseCv)($userId, $details->cvId, $application->details->cvId);
        $this->applications->update($application->changedTo($details, $now));
    }

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function stage(string $userId, string $id, string $status): void
    {
        $this->change($userId, $id, static fn (ExternalApplicationDetails $details): ExternalApplicationDetails => $details->atStage($status));
    }

    /**
     * Sets, moves or clears the follow-up. Passing neither clears both.
     *
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function followUp(string $userId, string $id, ?string $on, ?string $nextAction): void
    {
        $this->change($userId, $id, static fn (ExternalApplicationDetails $details): ExternalApplicationDetails => $details->withFollowUp($on, $nextAction));
    }

    /**
     * @param  Closure(ExternalApplicationDetails): ExternalApplicationDetails  $change
     *
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    private function change(string $userId, string $id, Closure $change): void
    {
        $application = $this->application($userId, $id);

        try {
            $details = $change($application->details);
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }

        $this->applications->update($application->changedTo($details, $this->clock->now()->toDateTimeImmutable()));
    }

    /**
     * @throws WorkflowItemNotFound
     */
    private function application(string $userId, string $id): ExternalApplication
    {
        return $this->applications->find($userId, $id) ?? throw new WorkflowItemNotFound('That application was not found.');
    }
}
