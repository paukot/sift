<?php

namespace App\Modules\Sources\Domain;

use InvalidArgumentException;

final readonly class CircuitBreakerConfig
{
    public function __construct(
        public float $parseFailureRatioThreshold = 0.5,
        public int $parseFailureMinSample = 5,
        public int $consecutiveParseFailureRuns = 3,
        public int $consecutiveFailedRuns = 1,
        public int $consecutiveEmptyDiscoveryRuns = 2,
        public int $initialCooldownSeconds = 900,
        public int $maxCooldownSeconds = 86400,
        public int $accessBlockedInitialCooldownSeconds = 3600,
        public int $alertAfterConsecutiveFailures = 3,
    ) {
        if ($parseFailureRatioThreshold <= 0.0 || $parseFailureRatioThreshold > 1.0) {
            throw new InvalidArgumentException('Parse failure ratio threshold must be between 0 (exclusive) and 1.');
        }

        if ($parseFailureMinSample < 1 || $consecutiveParseFailureRuns < 1 || $consecutiveFailedRuns < 1 || $consecutiveEmptyDiscoveryRuns < 1) {
            throw new InvalidArgumentException('Circuit breaker sample and consecutive run thresholds must be at least 1.');
        }

        if ($initialCooldownSeconds < 1 || $accessBlockedInitialCooldownSeconds < 1 || $maxCooldownSeconds < $initialCooldownSeconds) {
            throw new InvalidArgumentException('Circuit breaker cooldown bounds are invalid.');
        }
    }
}
