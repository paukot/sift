<?php

namespace App\Modules\Notifications\Application;

use InvalidArgumentException;

/**
 * Raised when channel or rule configuration fails application validation.
 */
final class ChannelConfigurationInvalid extends InvalidArgumentException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
