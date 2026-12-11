<?php

namespace App\Modules\Taxonomy\Application\Data;

use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * A canonical term as other modules see it: type and stable code. The term id
 * is resolved through TaxonomyTermLookup.
 */
final readonly class TermRef
{
    public function __construct(
        public TaxonomyType $type,
        public string $code,
        public string $displayName,
    ) {}
}
