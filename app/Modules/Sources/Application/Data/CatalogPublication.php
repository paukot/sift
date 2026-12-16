<?php

namespace App\Modules\Sources\Application\Data;

/**
 * What publishing the catalog definition of one source did.
 */
final readonly class CatalogPublication
{
    /**
     * @param  list<string>  $changes  What differs from the previous version; empty when nothing was published.
     */
    public function __construct(
        public string $sourceCode,
        public bool $published,
        public int $version,
        public array $changes,
        public bool $revoked = false,
    ) {}
}
