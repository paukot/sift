<?php

namespace App\Modules\Notifications\Application;

use RuntimeException;

/**
 * Raised when a requested notification rule does not exist for the owner.
 */
final class RuleNotFound extends RuntimeException
{
    public static function withId(string $ruleId): self
    {
        return new self(sprintf('Notification rule [%s] was not found.', $ruleId));
    }
}
