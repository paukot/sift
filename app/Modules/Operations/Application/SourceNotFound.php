<?php

namespace App\Modules\Operations\Application;

use RuntimeException;

/**
 * No source is registered with the requested code.
 */
final class SourceNotFound extends RuntimeException
{
    public static function withCode(string $sourceCode): self
    {
        return new self(sprintf('No source is registered with code "%s".', $sourceCode));
    }
}
