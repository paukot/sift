<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

/**
 * The effective policy version of a source, reduced to what the owner reads.
 */
final readonly class PolicySummary
{
    /**
     * @param  list<string>  $allowedHosts
     * @param  list<string>  $allowedPaths  Each as "host path".
     * @param  list<string>  $forbiddenPaths
     */
    public function __construct(
        public int $version,
        public string $status,
        public string $acquisitionMethod,
        public bool $automatedAccessAllowed,
        public bool $storeRawBodyAllowed,
        public bool $storeDescriptionAllowed,
        public bool $thirdPartyAiAllowed,
        public int $requestsPerMinute,
        public int $maxConcurrency,
        public array $allowedHosts,
        public array $allowedPaths,
        public array $forbiddenPaths,
        public bool $linkBackRequired,
        public bool $showSourceName,
        public DateTimeImmutable $effectiveFrom,
        public ?DateTimeImmutable $robotsReviewedAt,
        public ?DateTimeImmutable $termsReviewedAt,
        public ?DateTimeImmutable $nextReviewAt,
        public ?string $reviewer,
        public ?string $decisionNotes,
        /** For example "Mon-Fri 08:00-18:00 Europe/Warsaw"; null when the source may be polled at any time. */
        public ?string $pollingWindow = null,
    ) {}
}
