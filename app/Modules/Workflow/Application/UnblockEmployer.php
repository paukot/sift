<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\BlockedEmployers;

final readonly class UnblockEmployer
{
    public function __construct(private BlockedEmployers $blocked) {}

    /**
     * @return string the company that is no longer blocked
     *
     * @throws WorkflowItemNotFound
     */
    public function __invoke(string $userId, string $blockId): string
    {
        return $this->blocked->unblock($userId, $blockId) ?? throw new WorkflowItemNotFound("Block {$blockId} was not found.");
    }
}
