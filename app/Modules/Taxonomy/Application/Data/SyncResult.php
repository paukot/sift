<?php

namespace App\Modules\Taxonomy\Application\Data;

/**
 * What `taxonomy:sync` did. `changed` is false when the active version already
 * had the dictionary's content hash.
 */
final readonly class SyncResult
{
    public function __construct(
        public bool $changed,
        public string $bundle,
        public string $dictionaryVersion,
        public int $version,
        public string $contentHash,
        public int $termCount,
        public int $aliasCount,
    ) {}
}
