<?php

namespace App\Modules\Ingestion\Domain;

use DomainException;

/**
 * A poll was requested for a source that cannot even have a run recorded:
 * it is not registered, or it has no policy version to point the run at.
 */
final class SourceNotPollable extends DomainException
{
    public static function unknown(string $sourceCode): self
    {
        return new self(sprintf('No source is registered with code "%s".', $sourceCode));
    }

    public static function withoutPolicy(string $sourceCode): self
    {
        return new self(sprintf('Source "%s" has no effective policy version.', $sourceCode));
    }
}
