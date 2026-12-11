<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * One canonical term of a dictionary. `meta` carries facts the normalizer
 * needs but the database does not store, such as a seniority rank or the kind
 * and country of a location.
 */
final readonly class DictionaryTerm
{
    /**
     * @param  array<string, string|int>  $meta
     */
    public function __construct(
        public TaxonomyType $type,
        public string $code,
        public string $displayName,
        public ?string $parentCode = null,
        public array $meta = [],
    ) {}

    public function key(): string
    {
        return $this->type->value.'|'.$this->code;
    }
}
