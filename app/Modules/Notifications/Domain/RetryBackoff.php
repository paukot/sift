<?php

namespace App\Modules\Notifications\Domain;

/**
 * Bounded retry backoff policy honoring provider Retry-After hints (docs/07, section 10).
 */
final class RetryBackoff
{
    public const MAX_ATTEMPTS = 5;

    public const MAX_DELAY_SECONDS = 3600;

    /** @var list<int> */
    private const SCHEDULE_SECONDS = [30, 120, 300, 900, 1800];

    /**
     * Whether another attempt is permitted after a retryable failure on $attemptNumber.
     */
    public static function canRetry(int $attemptNumber): bool
    {
        return $attemptNumber < self::MAX_ATTEMPTS;
    }

    /**
     * Compute the next delay in seconds before retrying after $attemptNumber failed.
     */
    public static function delaySeconds(int $attemptNumber, ?int $retryAfterSeconds = null): int
    {
        $index = max(0, min(count(self::SCHEDULE_SECONDS) - 1, $attemptNumber - 1));
        $base = self::SCHEDULE_SECONDS[$index];
        $hint = $retryAfterSeconds !== null ? max(0, $retryAfterSeconds) : 0;

        return min(self::MAX_DELAY_SECONDS, max($base, $hint));
    }
}
