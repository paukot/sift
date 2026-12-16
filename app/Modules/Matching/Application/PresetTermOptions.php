<?php

namespace App\Modules\Matching\Application;

use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * The taxonomy terms a preset may refer to, for the form's autocomplete.
 */
final readonly class PresetTermOptions
{
    /** The kinds of term that appear in a preset configuration. */
    public const TYPES = ['technology', 'role', 'seniority', 'contract'];

    public function __construct(private TaxonomyTermLookup $terms) {}

    /**
     * @param  value-of<self::TYPES>  $type
     * @return list<array{code: string, label: string}>
     */
    public function __invoke(string $type): array
    {
        return array_map(
            static fn (TermRef $term): array => ['code' => $term->code, 'label' => $term->displayName],
            $this->terms->termsOfType(TaxonomyType::from($type)),
        );
    }
}
