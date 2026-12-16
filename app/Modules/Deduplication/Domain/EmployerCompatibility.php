<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Mandatory employer compatibility gate for automatic merging (docs/06, section 8).
 */
enum EmployerCompatibility: string
{
    case Exact = 'exact';
    case Alias = 'alias';
    case Conflict = 'conflict';
    case Unknown = 'unknown';

    public function isCompatible(): bool
    {
        return $this === self::Exact || $this === self::Alias;
    }
}
