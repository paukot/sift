<?php

namespace App\Modules\Notifications\Application\Data;

use InvalidArgumentException;

/**
 * Proof that the channel accepted a message. Only a receipt may move an outbox
 * item to sent. The message ID is sanitized provider metadata, never a secret.
 */
final readonly class DeliveryReceipt
{
    public function __construct(
        public string $messageId,
        public bool $duplicate = false,
    ) {
        if ($messageId === '') {
            throw new InvalidArgumentException('A delivery receipt needs a message ID.');
        }
    }
}
