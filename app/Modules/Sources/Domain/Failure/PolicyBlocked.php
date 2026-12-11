<?php

namespace App\Modules\Sources\Domain\Failure;

use App\Modules\Sources\Domain\DenialReason;

/**
 * The policy gate refused the request. It is thrown before any network I/O.
 * Throttling denials and a closed polling window are retryable after the
 * delay; all others last until the policy changes.
 */
final class PolicyBlocked extends SourceFailure
{
    public function __construct(
        public readonly DenialReason $reason,
        string $message,
        ?string $sourceCode = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, $sourceCode, $reason->value);
    }

    public function category(): FailureCategory
    {
        return FailureCategory::PolicyBlocked;
    }

    public function isRetryable(): bool
    {
        return $this->reason->isTransient();
    }
}
