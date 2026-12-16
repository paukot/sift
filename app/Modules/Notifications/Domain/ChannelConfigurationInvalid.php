<?php

namespace App\Modules\Notifications\Domain;

use InvalidArgumentException;

/**
 * Raised when channel or rule configuration fails domain validation.
 */
final class ChannelConfigurationInvalid extends InvalidArgumentException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
