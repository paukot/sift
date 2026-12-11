<?php

namespace Tests\Support;

use App\Modules\Taxonomy\Application\Contracts\DictionarySource;
use App\Modules\Taxonomy\Application\Data\RawListingFacets;
use App\Modules\Taxonomy\Application\ListingFacetNormalizer;
use App\Modules\Taxonomy\Domain\Dictionary;
use App\Modules\Taxonomy\Domain\DictionaryFactory;
use App\Modules\Taxonomy\Infrastructure\Persistence\CodeDictionarySource;

/**
 * Builders for taxonomy tests: the real in-code dictionary, its raw
 * definition (to derive modified copies), and a normalizer over either.
 */
final class TaxonomyFixtures
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        /** @var array<string, mixed> $definition */
        $definition = require dirname(__DIR__, 2).'/app/Modules/Taxonomy/Resources/dictionaries/'.CodeDictionarySource::DEFINITION_FILE;

        return $definition;
    }

    public static function dictionary(): Dictionary
    {
        return (new CodeDictionarySource)->current();
    }

    public static function normalizer(): ListingFacetNormalizer
    {
        return new ListingFacetNormalizer(new CodeDictionarySource);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public static function sourceFor(array $definition): DictionarySource
    {
        $dictionary = (new DictionaryFactory)->fromDefinition($definition);

        return new class($dictionary) implements DictionarySource
        {
            public function __construct(private readonly Dictionary $dictionary) {}

            public function current(): Dictionary
            {
                return $this->dictionary;
            }
        };
    }

    /**
     * @param  list<string>  $seniority
     * @param  list<string>  $workMode
     * @param  list<string>  $contract
     * @param  list<string>  $technology
     * @param  list<string>  $location
     */
    public static function raw(
        string $title = 'Developer',
        ?string $category = null,
        array $seniority = [],
        array $workMode = [],
        array $contract = [],
        array $technology = [],
        array $location = [],
        string $source = 'just_join_it',
    ): RawListingFacets {
        return new RawListingFacets(
            sourceCode: $source,
            title: $title,
            boardCategory: $category,
            seniorityLabels: $seniority,
            workModeLabels: $workMode,
            contractLabels: $contract,
            technologyLabels: $technology,
            locationTexts: $location,
        );
    }
}
