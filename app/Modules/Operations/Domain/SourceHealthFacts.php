<?php

namespace App\Modules\Operations\Domain;

use DateTimeImmutable;

/**
 * Everything the health judgement needs, already read from storage.
 */
final readonly class SourceHealthFacts
{
    public function __construct(
        public bool $enabled,
        /** True when the policy gate refuses the source as a whole (status, review expiry, no policy). */
        public bool $policyBlocksPolling,
        /** Outcome of the newest run that reached a final status, or null when none has. */
        public ?LastRunOutcome $lastFinishedOutcome,
        public ?DateTimeImmutable $lastSucceededAt,
        /** True when the last run recorded an incident (for example an access block). */
        public bool $incidentOpen,
        public int $pollIntervalSeconds,
    ) {}
}
