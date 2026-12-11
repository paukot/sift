<?php

namespace App\Modules\Sources\Domain;

use DomainException;

final class UnknownSource extends DomainException
{
    public static function withCode(string $sourceCode): self
    {
        return new self(sprintf('No source is registered with code "%s".', $sourceCode));
    }
}
