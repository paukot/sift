<?php

namespace App\Modules\Notifications\Domain;

/**
 * Recorded outcome of one notification delivery attempt (docs/05, section 10).
 */
enum AttemptResult: string
{
    case Sent = 'sent';
    case Duplicate = 'duplicate';
    case RetryableFailure = 'retryable_failure';
    case PermanentFailure = 'permanent_failure';
}
