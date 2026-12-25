<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * A hand-entered application as it was typed, not yet checked.
 */
final readonly class ExternalApplicationInput
{
    public function __construct(
        public string $company,
        public string $title,
        public ?string $url,
        public string $appliedOn,
        public string $status,
        public ?string $channel,
        public ?string $followUpOn,
        public ?string $nextAction,
        public ?string $notes,
        public ?string $cvId = null,
    ) {}
}
