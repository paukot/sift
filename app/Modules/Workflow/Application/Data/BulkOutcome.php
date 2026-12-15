<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * What a bulk action did. A vacancy that cannot make the move (an applied one
 * cannot be dismissed, a seen one is not marked seen again) is skipped, not an
 * error; the action as a whole is all or nothing.
 */
final readonly class BulkOutcome
{
    /**
     * @param  list<string>  $changedClusterIds
     * @param  list<string>  $skippedClusterIds
     */
    public function __construct(
        public array $changedClusterIds,
        public array $skippedClusterIds,
    ) {}

    public function changed(): int
    {
        return count($this->changedClusterIds);
    }

    public function skipped(): int
    {
        return count($this->skippedClusterIds);
    }
}
