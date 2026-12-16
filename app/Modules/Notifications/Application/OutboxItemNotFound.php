<?php

namespace App\Modules\Notifications\Application;

use RuntimeException;

/**
 * Raised when a requested outbox item does not exist for the owner.
 */
final class OutboxItemNotFound extends RuntimeException
{
    public static function withId(string $outboxId): self
    {
        return new self(sprintf('Notification outbox item [%s] was not found.', $outboxId));
    }
}
