<?php

namespace App\Modules\Ingestion\Domain;

/**
 * Result of classifying one ingestion failure (docs/04, section 9). Pure value
 * object without cross-module dependencies.
 */
final readonly class FailureDisposition
{
    public const BREAKER_NONE = 'none';

    public const BREAKER_ACCESS_BLOCKED = 'access_blocked';

    public const BREAKER_PARSE_FAILURE = 'parse_failure';

    public const BREAKER_RUN_FAILURE = 'run_failure';

    public const HEALTH_NONE = 'none';

    public const HEALTH_DEGRADED = 'degraded';

    public const HEALTH_INCIDENT = 'incident';

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $category,
        public string $code,
        public bool $retryable,
        public bool $stopsSource,
        public bool $quarantine,
        public bool $countsAsParseFailure,
        public ?IngestionRunStatus $runStatus,
        public string $breakerImpact,
        public string $healthImpact,
        public string $sanitizedMessage,
        public array $context = [],
    ) {}
}
