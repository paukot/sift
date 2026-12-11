<?php

namespace App\Modules\Ingestion\Domain;

use DateTimeImmutable;

/**
 * When a source is due for its next poll (docs/04, section 4.1): the last run
 * plus the source's interval plus a jitter. The jitter is derived from the
 * source code, never random, so every source drifts to its own stable offset
 * and the schedule is reproducible in tests and across scheduler processes.
 */
final readonly class PollSchedule
{
    /**
     * @param  array<string, int>  $intervalMinutesBySource  Overrides of the default interval, in minutes.
     */
    public function __construct(
        private int $defaultIntervalMinutes,
        private int $maxJitterSeconds,
        private array $intervalMinutesBySource = [],
    ) {}

    public function intervalSecondsFor(string $sourceCode): int
    {
        $minutes = $this->intervalMinutesBySource[$sourceCode] ?? $this->defaultIntervalMinutes;

        return max(1, $minutes) * 60;
    }

    /**
     * A stable offset between zero and the configured maximum, capped at half
     * the interval so jitter never delays a source by more than that.
     */
    public function jitterSecondsFor(string $sourceCode): int
    {
        $cap = min(max(0, $this->maxJitterSeconds), intdiv($this->intervalSecondsFor($sourceCode), 2));

        return crc32($sourceCode) % ($cap + 1);
    }

    /**
     * A source that never ran is due immediately.
     */
    public function nextDueAt(string $sourceCode, ?DateTimeImmutable $lastRunAt, DateTimeImmutable $now): DateTimeImmutable
    {
        if ($lastRunAt === null) {
            return $now;
        }

        $seconds = $this->intervalSecondsFor($sourceCode) + $this->jitterSecondsFor($sourceCode);

        return $lastRunAt->modify('+'.$seconds.' seconds');
    }

    public function isDue(string $sourceCode, ?DateTimeImmutable $lastRunAt, DateTimeImmutable $now): bool
    {
        return $this->nextDueAt($sourceCode, $lastRunAt, $now) <= $now;
    }
}
