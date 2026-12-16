<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

/**
 * One source on the health page. Every judgement (state, whether the admin may
 * enable or run it, and why not) is made on the server; the page only shows it.
 */
final readonly class SourceHealthRow
{
    public function __construct(
        public string $code,
        public string $name,
        public string $baseUrl,
        public bool $enabled,
        /** One of healthy, degraded, blocked, disabled, never_run. */
        public string $state,
        public string $stateReason,
        public ?string $policyStatus,
        public ?int $policyVersion,
        /** One of current, due_soon, expired; expired also when there is no review date or no policy. */
        public string $policyReviewState,
        public ?DateTimeImmutable $policyNextReviewAt,
        public ?IngestionRunSummary $lastAttemptedRun,
        public ?DateTimeImmutable $lastSucceededAt,
        public bool $incidentOpen,
        /** Null when the source can be enabled, or already is; otherwise the reason it cannot be. */
        public ?string $enableBlockedReason,
        /** Null when a manual run may be requested; otherwise the reason it may not. */
        public ?string $runBlockedReason,
        public ?DateTimeImmutable $runAvailableAt,
        /** Null when the source may be polled at any time. */
        public ?PollingWindowStatus $pollingWindow = null,
        public ?CircuitStatus $circuit = null,
        public ?AdapterHealthMetrics $metrics = null,
        public ?SourceListingCounts $listingCounts = null,
    ) {}
}
