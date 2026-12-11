<?php

namespace App\Modules\Summaries\Domain;

use RuntimeException;

/**
 * The summary provider could not produce a summary (quota, outage, timeout).
 * The core flow continues without a summary (docs/07, section 5); a retryable
 * failure may be tried again later, a permanent one must not be.
 */
final class SummaryUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct($message);
    }
}
