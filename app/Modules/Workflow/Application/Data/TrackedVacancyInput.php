<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * An application to a fetched vacancy as the user typed it, not yet checked.
 */
final readonly class TrackedVacancyInput
{
    public function __construct(
        public string $clusterId,
        public string $appliedOn,
        public ?string $appliedListingId,
        public string $status,
        public ?string $followUpOn,
        public ?string $nextAction,
        public ?string $notes,
        public ?string $cvId = null,
    ) {}
}
