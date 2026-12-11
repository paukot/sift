<?php

namespace App\Modules\Taxonomy\Application\Contracts;

use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * Resolves canonical term codes to the ids stored in taxonomy_terms, for
 * modules that reference terms (Listings). It never creates a term: an unknown
 * code returns null and the caller decides what to record.
 */
interface TaxonomyTermLookup
{
    public function termId(TaxonomyType $type, string $code): ?string;

    /**
     * @param  list<string>  $codes
     * @return array<string, string> term id by code, only for the codes that exist
     */
    public function termIds(TaxonomyType $type, array $codes): array;
}
