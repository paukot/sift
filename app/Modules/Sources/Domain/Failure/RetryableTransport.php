<?php

namespace App\Modules\Sources\Domain\Failure;

use Throwable;

/**
 * Timeout, connection failure or transient 5xx: retry with bounded jitter. A
 * server error may carry a Retry-After hint, which is then honoured.
 */
final class RetryableTransport extends SourceFailure
{
    public function __construct(
        string $message,
        ?string $sourceCode = null,
        ?string $reasonCode = null,
        ?Throwable $previous = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, $sourceCode, $reasonCode, $previous);
    }

    public function category(): FailureCategory
    {
        return FailureCategory::RetryableTransport;
    }
}
