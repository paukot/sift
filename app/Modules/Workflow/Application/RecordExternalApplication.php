<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Data\ExternalApplicationInput;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\ExternalApplicationDetails;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

/**
 * Adds an application the user made outside Sift.
 */
final readonly class RecordExternalApplication
{
    public function __construct(
        private ExternalApplicationRepository $applications,
        private ChooseSentCv $chooseCv,
        private Clock $clock,
    ) {}

    /**
     * @return string the id of the new application
     *
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, ExternalApplicationInput $input): string
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        try {
            $details = ExternalApplicationDetails::from(
                $input->company, $input->title, $input->url, $input->appliedOn, $input->status,
                $input->channel, $input->followUpOn, $input->nextAction, $input->notes, $now, $input->cvId,
            );
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }

        ($this->chooseCv)($userId, $details->cvId);

        $id = (string) Str::uuid7();
        $this->applications->add(new ExternalApplication($id, $userId, $details, $now, $now));

        return $id;
    }
}
