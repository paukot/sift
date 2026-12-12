<?php

namespace App\Modules\Ingestion\Application\Data;

use InvalidArgumentException;

/**
 * What one run may spend on detail fetches of one source, after the adapter's
 * capabilities, the policy and the configuration have been combined.
 *
 * - `maxFetchesPerRun`: backlog entries one run may activate (0 activates none);
 * - `recheckAfterDays`: age of a tracked listing's last detail fetch after
 *   which it is fetched again;
 * - `requestsPerMinute`: the slowest of the adapter's safe rate and the
 *   policy's rate; jobs of the source are spaced 60 / this seconds apart;
 * - `maxAttempts`: retryable failures one task may have before it fails.
 */
final readonly class FetchBudget
{
    public function __construct(
        public int $maxFetchesPerRun,
        public int $recheckAfterDays,
        public int $requestsPerMinute,
        public int $maxAttempts,
    ) {
        if ($maxFetchesPerRun < 0 || $recheckAfterDays < 1 || $requestsPerMinute < 1 || $maxAttempts < 1) {
            throw new InvalidArgumentException('A fetch budget needs a non-negative fetch limit and positive recheck, rate and attempt values.');
        }
    }

    /**
     * Seconds between two jobs of the source so that no more than the allowed
     * number of requests per minute can ever be due at once.
     */
    public function spacingSeconds(): int
    {
        return (int) ceil(60 / $this->requestsPerMinute);
    }
}
