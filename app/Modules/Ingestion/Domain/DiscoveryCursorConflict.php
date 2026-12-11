<?php

namespace App\Modules\Ingestion\Domain;

use RuntimeException;

/**
 * The stored discovery cursor changed between reading it and writing the next
 * position (optimistic lock on `version`). Another worker moved it, so this
 * attempt must stop without overwriting that progress; the poll job retries
 * and resumes from whatever is stored then.
 */
final class DiscoveryCursorConflict extends RuntimeException
{
    public static function forSource(string $sourceId, int $expectedVersion): self
    {
        return new self(sprintf('The discovery cursor of source %s is no longer at version %d.', $sourceId, $expectedVersion));
    }
}
