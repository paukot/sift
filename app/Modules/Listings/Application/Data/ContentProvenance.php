<?php

namespace App\Modules\Listings\Application\Data;

use DateTimeImmutable;

/**
 * Where and when the content was acquired. Stored in the snapshot's source
 * attributes under `_provenance`, never hashed.
 */
final readonly class ContentProvenance
{
    public function __construct(
        public string $url,
        public DateTimeImmutable $acquiredAt,
    ) {}
}
