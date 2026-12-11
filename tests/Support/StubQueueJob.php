<?php

namespace Tests\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Queue\Job as JobContract;
use Illuminate\Queue\Jobs\Job;

/**
 * Minimal queue job record for tests that need the job ID, queue and attempt
 * a worker would expose, without a queue backend.
 */
final class StubQueueJob extends Job implements JobContract
{
    public function __construct(
        Container $container,
        private readonly string $jobId,
        string $queue,
        private readonly int $attemptNumber,
    ) {
        $this->container = $container;
        $this->queue = $queue;
        $this->connectionName = 'redis';
    }

    public function attempts(): int
    {
        return $this->attemptNumber;
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }

    public function getRawBody(): string
    {
        return '{}';
    }
}
