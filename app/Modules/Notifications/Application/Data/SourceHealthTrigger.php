<?php

namespace App\Modules\Notifications\Application\Data;

/**
 * Trigger emitted when a source's circuit breaker has paused it for a sustained failure.
 */
final readonly class SourceHealthTrigger
{
    public function __construct(
        public string $sourceCode,
        public string $circuitState,
        public string $reason,
        public int $consecutiveFailures,
        public ?int $cooldownSeconds,
    ) {}
}
