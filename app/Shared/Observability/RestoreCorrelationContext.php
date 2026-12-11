<?php

namespace App\Shared\Observability;

use Closure;
use Illuminate\Contracts\Queue\Job;

/**
 * Job middleware that puts the dispatching work's correlation ID, the queue
 * job ID, queue name and attempt number into the log context while the job
 * runs, then restores whatever was there before (jobs may run inline).
 */
final readonly class RestoreCorrelationContext
{
    public function __construct(private LogContext $context) {}

    public function handle(object $job, Closure $next): mixed
    {
        $previous = $this->context->snapshot();

        try {
            if ($job instanceof CorrelatedJob) {
                $this->context->useCorrelationId($job->correlationId());
            } else {
                $this->context->ensureCorrelationId();
            }

            $this->context->add($this->queueFields($job));

            return $next($job);
        } finally {
            $this->context->restore($previous);
        }
    }

    /**
     * @return array<string, scalar|null>
     */
    private function queueFields(object $job): array
    {
        $queueJob = property_exists($job, 'job') ? $job->job : null;

        if (! $queueJob instanceof Job) {
            return [];
        }

        $jobId = $queueJob->getJobId();

        return [
            LogContext::JOB_ID => $jobId === '' ? null : (string) $jobId,
            LogContext::QUEUE => $queueJob->getQueue(),
            LogContext::ATTEMPT => $queueJob->attempts(),
        ];
    }
}
