<?php

namespace App\Modules\Sources\Domain;

use LogicException;

final class NoAdapterRegistered extends LogicException
{
    public static function forSource(string $sourceCode): self
    {
        return new self(sprintf('No adapter is registered for source "%s".', $sourceCode));
    }
}
