<?php

namespace App\Modules\Notifications\Domain;

use RuntimeException;

/**
 * A notification gateway could not deliver a message (docs/07, section 10).
 * A retryable failure (rate limit, network, 5xx) may be retried with backoff,
 * and the retry hint is honoured when given; a permanent one (revoked
 * credentials, forbidden recipient) must not be. The message is sanitized: it
 * never holds a token or webhook URL.
 */
final class DeliveryFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct($message);
    }
}
