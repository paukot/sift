<?php

namespace App\Modules\Sources\Domain;

use DomainException;

/**
 * A source may only be enabled while its effective policy allows network access.
 */
final class SourceCannotBeEnabled extends DomainException
{
    public static function because(string $sourceCode, string $reason): self
    {
        return new self(sprintf('Source "%s" cannot be enabled: %s.', $sourceCode, $reason));
    }
}
