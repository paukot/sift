<?php

namespace App\Shared\Observability;

/**
 * A queued job that carries the correlation ID of the work that dispatched it.
 * The ID travels in the serialized job payload as a plain string and is
 * restored into the log context by RestoreCorrelationContext in the worker.
 */
interface CorrelatedJob
{
    public function correlationId(): CorrelationId;
}
