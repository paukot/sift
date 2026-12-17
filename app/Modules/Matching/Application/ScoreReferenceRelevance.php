<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\InputTerm;
use App\Modules\Matching\Domain\ReferenceProfile;
use App\Modules\Matching\Domain\ReferenceRelevance;
use App\Modules\Matching\Domain\TermLevel;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\ReferenceSignals;
use App\Modules\Taxonomy\Application\Contracts\DictionarySource;
use App\Modules\Taxonomy\Application\Data\RawListingFacets;
use App\Modules\Taxonomy\Application\ListingFacetNormalizer;
use App\Modules\Taxonomy\Domain\Dictionary;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * Scores discovery references against the active preset versions of enabled
 * presets (ReferenceRelevance, MatchingVersions::RELEVANCE), so ingestion can
 * fetch the likely matches first. Each call reads the active presets once and
 * scores a whole page; with no active preset every score is 0 and nothing is
 * normalised.
 *
 * A reference's board signals (ReferenceSignals) go through the same
 * dictionary as a committed listing, so a label or a title word counts only
 * when the taxonomy recognises it, and a term covers its parents (php-8 covers
 * php).
 */
final readonly class ScoreReferenceRelevance
{
    public function __construct(
        private PresetRepository $presets,
        private ListingFacetNormalizer $normalizer,
        private DictionarySource $dictionaries,
    ) {}

    /**
     * @param  list<ListingReference>  $references
     * @return array<string, int> relevance by external id
     */
    public function __invoke(string $sourceCode, array $references): array
    {
        $configurations = array_map(static fn (PresetVersion $version) => $version->configuration, $this->presets->activeVersions());
        $scores = [];

        if ($configurations === []) {
            foreach ($references as $reference) {
                $scores[$reference->externalId] = 0;
            }

            return $scores;
        }

        $dictionary = $this->dictionaries->current();

        foreach ($references as $reference) {
            $scores[$reference->externalId] = ReferenceRelevance::score($this->profile($sourceCode, $reference, $dictionary), $configurations);
        }

        return $scores;
    }

    private function profile(string $sourceCode, ListingReference $reference, Dictionary $dictionary): ReferenceProfile
    {
        $signals = ReferenceSignals::of($reference);
        $title = $signals->title ?? '';
        $facets = $this->normalizer->normalize(new RawListingFacets(
            sourceCode: $sourceCode,
            title: $title,
            boardCategory: $signals->category,
            seniorityLabels: $signals->seniority,
            technologyLabels: $signals->technologies,
        ));

        $terms = array_map(
            fn ($technology): InputTerm => new InputTerm($technology->term->code, TermLevel::Mentioned, $this->ancestors($dictionary, $technology->term->code)),
            $facets->technologies,
        );

        return new ReferenceProfile($title, $terms, $facets->seniorityCodes());
    }

    /**
     * @return list<string>
     */
    private function ancestors(Dictionary $dictionary, string $code): array
    {
        $ancestors = [];
        $parent = $dictionary->term(TaxonomyType::Technology, $code)?->parentCode;

        while ($parent !== null && ! in_array($parent, $ancestors, true)) {
            $ancestors[] = $parent;
            $parent = $dictionary->term(TaxonomyType::Technology, $parent)?->parentCode;
        }

        return $ancestors;
    }
}
