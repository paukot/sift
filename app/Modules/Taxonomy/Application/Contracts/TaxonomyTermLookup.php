<?php

namespace App\Modules\Taxonomy\Application\Contracts;

use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * Resolves canonical term codes and ids stored in taxonomy_terms, for modules
 * that reference terms (Listings, Operations). It never creates a term: an
 * unknown code returns null and the caller decides what to record.
 */
interface TaxonomyTermLookup
{
    public function termId(TaxonomyType $type, string $code): ?string;

    /**
     * @param  list<string>  $codes
     * @return array<string, string> term id by code, only for the codes that exist
     */
    public function termIds(TaxonomyType $type, array $codes): array;

    /**
     * @param  list<string>  $ids
     * @return array<string, TermRef> term reference by term id, only for the ids that exist
     */
    public function termsByIds(array $ids): array;

    /**
     * The codes of each term's ancestors, nearest parent first (php-8 has php).
     * A term without a parent maps to an empty list; an unknown id is left out.
     *
     * @param  list<string>  $ids
     * @return array<string, list<string>> ancestor codes by term id
     */
    public function ancestorCodes(array $ids): array;

    /**
     * @return list<TermRef> active terms of the given taxonomy type, ordered for display
     */
    public function termsOfType(TaxonomyType $type): array;
}
