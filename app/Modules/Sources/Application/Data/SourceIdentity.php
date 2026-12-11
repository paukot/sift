<?php

namespace App\Modules\Sources\Application\Data;

/**
 * Stable identifiers of a registered source, for modules that reference a
 * source by its database ID (ingestion runs) while callers use its code.
 */
final readonly class SourceIdentity
{
    public function __construct(
        public string $id,
        public string $code,
    ) {}
}
