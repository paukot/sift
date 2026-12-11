<?php

namespace App\Modules\Sources\Domain\Failure;

/**
 * The source answered 429. The Retry-After hint, when present, must be honoured.
 */
final class RateLimited extends SourceFailure
{
    public function __construct(
        string $message,
        ?string $sourceCode = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, $sourceCode, 'http_429');
    }

    public function category(): FailureCategory
    {
        return FailureCategory::RateLimited;
    }
}
