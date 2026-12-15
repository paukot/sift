<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Data\JobNote;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Modules\Workflow\Domain\NoteText;
use App\Shared\Clock\Clock;

/**
 * Adds a private note to a vacancy. Notes belong to the user and the vacancy,
 * so they survive the source listing being removed.
 */
final readonly class AddJobNote
{
    public function __construct(
        private ClusterRepository $clusters,
        private JobNoteRepository $notes,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, string $clusterId, string $text): JobNote
    {
        try {
            $note = NoteText::from($text);
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }

        if ($this->clusters->find($clusterId) === null) {
            throw new WorkflowItemNotFound('That vacancy was not found.');
        }

        return $this->notes->add($userId, $clusterId, $note, $this->clock->now()->toDateTimeImmutable());
    }
}
