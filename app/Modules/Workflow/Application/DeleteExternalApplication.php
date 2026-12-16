<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;

/**
 * Removes a hand-entered application for good.
 */
final readonly class DeleteExternalApplication
{
    public function __construct(private ExternalApplicationRepository $applications) {}

    /**
     * @throws WorkflowItemNotFound
     */
    public function __invoke(string $userId, string $id): void
    {
        if (! $this->applications->delete($userId, $id)) {
            throw new WorkflowItemNotFound('That application was not found.');
        }
    }
}
