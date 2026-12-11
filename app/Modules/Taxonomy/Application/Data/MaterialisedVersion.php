<?php

namespace App\Modules\Taxonomy\Application\Data;

/**
 * The materialised (database) version of a dictionary bundle: its row id, the
 * per-bundle version number and the content hash it was built from.
 */
final readonly class MaterialisedVersion
{
    public function __construct(
        public string $id,
        public int $version,
        public string $contentHash,
    ) {}
}
