<?php

namespace App\Modules\Ingestion\Application\Data;

/**
 * What one execution of a fetch job left behind, for the job that ran it:
 * either the work is over (the task is final or was not ours), or the job must
 * release itself and run again after the given number of seconds.
 */
final readonly class FetchResult
{
    private function __construct(
        public bool $release,
        public int $releaseAfterSeconds,
    ) {}

    public static function finished(): self
    {
        return new self(false, 0);
    }

    public static function releaseAfter(int $seconds): self
    {
        return new self(true, max(1, $seconds));
    }
}
