<?php

namespace App\Modules\Taxonomy\Application;

use App\Modules\Taxonomy\Application\Contracts\DictionarySource;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyDictionaryStore;
use App\Modules\Taxonomy\Application\Data\SyncResult;
use App\Shared\Clock\Clock;
use LogicException;

/**
 * Materialises the in-code dictionary into the taxonomy tables, idempotently.
 *
 * An active version with the same content hash means nothing changes. A
 * different hash (any edit of the dictionary) activates a new version, retires
 * the old one, upserts terms by (type, code) so term ids stay stable, and
 * rewrites the aliases for the new version. A dictionary with colliding
 * aliases is refused before anything is written.
 */
final class SyncTaxonomyDictionary
{
    public function __construct(
        private readonly DictionarySource $dictionarySource,
        private readonly TaxonomyDictionaryStore $store,
        private readonly Clock $clock,
    ) {}

    public function __invoke(): SyncResult
    {
        $dictionary = $this->dictionarySource->current();
        $collisions = $dictionary->collisions();

        if ($collisions !== []) {
            throw new LogicException('Dictionary "'.$dictionary->version.'" has colliding aliases: '.implode('; ', $collisions));
        }

        $hash = $dictionary->contentHash();
        $active = $this->store->activeVersion($dictionary->bundle);
        $changed = false;

        if ($active === null || $active->contentHash !== $hash) {
            $active = $this->store->activate($dictionary, $this->clock->now());
            $changed = true;
        }

        return new SyncResult(
            changed: $changed,
            bundle: $dictionary->bundle,
            dictionaryVersion: $dictionary->version,
            version: $active->version,
            contentHash: $hash,
            termCount: count($dictionary->terms()),
            aliasCount: count($dictionary->aliases()),
        );
    }
}
