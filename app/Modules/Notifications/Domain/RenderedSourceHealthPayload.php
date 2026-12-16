<?php

namespace App\Modules\Notifications\Domain;

/**
 * Deterministic sustained source-health warning payload (docs/07, sections 6 and 9).
 */
final readonly class RenderedSourceHealthPayload
{
    public function __construct(
        public string $sourceCode,
        public string $sourceName,
        public string $circuitState,
        public string $reason,
        public int $consecutiveFailures,
        public string $cooldownSummary,
        public string $appSourceUrl,
    ) {}
}
