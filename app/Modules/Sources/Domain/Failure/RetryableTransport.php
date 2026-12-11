<?php

namespace App\Modules\Sources\Domain\Failure;

/**
 * Timeout, connection failure or transient 5xx: retry with bounded jitter.
 */
final class RetryableTransport extends SourceFailure
{
    public function category(): FailureCategory
    {
        return FailureCategory::RetryableTransport;
    }
}
