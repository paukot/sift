<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\JobNoteRepository;

/**
 * Deletes one of the user's own notes.
 */
final readonly class RemoveJobNote
{
    public function __construct(private JobNoteRepository $notes) {}

    /**
     * @throws WorkflowItemNotFound when the note does not exist or is not the user's
     */
    public function __invoke(string $userId, string $noteId): void
    {
        if (! $this->notes->remove($userId, $noteId)) {
            throw new WorkflowItemNotFound('That note was not found.');
        }
    }
}
