<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Data\ExternalApplicationInput;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\ExternalApplicationDetails;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Shared\Clock\Clock;

/**
 * Changes a hand-entered application: everything about it, or only its stage.
 */
final readonly class UpdateExternalApplication
{
    public function __construct(
        private ExternalApplicationRepository $applications,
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
                $input->channel, $input->followUpOn, $input->nextAction, $input->notes, $now,
            );
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }

        $this->applications->update($application->changedTo($details, $now));
    }

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function stage(string $userId, string $id, string $status): void
    {
        $application = $this->application($userId, $id);

        try {
            $details = $application->details->atStage($status);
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
