<?php

namespace App\Modules\Taxonomy\Application\Contracts;

use App\Modules\Taxonomy\Application\Data\MaterialisedVersion;
use App\Modules\Taxonomy\Domain\Dictionary;
use Carbon\CarbonImmutable;

/**
 * Persistence of materialised dictionary versions.
 */
interface TaxonomyDictionaryStore
{
    public function activeVersion(string $bundle): ?MaterialisedVersion;

    /**
     * Atomically retires the active version of the bundle, writes the next
     * version number as active, upserts the terms by (type, code) and writes
     * the aliases for the new version.
     */
    public function activate(Dictionary $dictionary, CarbonImmutable $now): MaterialisedVersion;
}
