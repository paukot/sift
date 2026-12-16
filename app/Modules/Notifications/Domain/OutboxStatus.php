<?php

namespace App\Modules\Notifications\Domain;

/**
 * Lifecycle states of a transactional notification outbox entry (docs/07, section 7).
 */
enum OutboxStatus: string
{
    case Pending = 'PENDING';
    case DeferredQuietHours = 'DEFERRED_QUIET_HOURS';
    case Sending = 'SENDING';
    case Sent = 'SENT';
    case RetryableFailure = 'RETRYABLE_FAILURE';
    case PermanentFailure = 'PERMANENT_FAILURE';
    case SuppressedDuplicate = 'SUPPRESSED_DUPLICATE';
    case SuppressedCooldown = 'SUPPRESSED_COOLDOWN';
}
