<?php

namespace App\Modules\Taxonomy\Application;

use App\Modules\Taxonomy\Application\Contracts\DictionarySource;
use App\Modules\Taxonomy\Application\Contracts\NormalizesListingFacets;
use App\Modules\Taxonomy\Application\Data\NormalizationWarning;
use App\Modules\Taxonomy\Application\Data\NormalizedFacets;
use App\Modules\Taxonomy\Application\Data\NormalizedLocation;
use App\Modules\Taxonomy\Application\Data\NormalizedTechnology;
use App\Modules\Taxonomy\Application\Data\RawListingFacets;
use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\AliasMatch;
use App\Modules\Taxonomy\Domain\AliasMatcher;
use App\Modules\Taxonomy\Domain\Dictionary;
use App\Modules\Taxonomy\Domain\LocationKind;
use App\Modules\Taxonomy\Domain\MatchContext;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Domain\TextNormalizer;
use App\Modules\Taxonomy\Domain\WorkMode;

/**
 * Turns the raw labels of a listing into canonical terms (docs/05, section 6).
 *
 * VERSIONING: NORMALIZER_VERSION identifies the rules in this class and the
 * dictionary version (for example "core-1") identifies the data. Any change in
 * behaviour, including a changed confidence, resolution rule or warning, MUST
 * bump NORMALIZER_VERSION, and any dictionary edit MUST bump the dictionary
 * version. Both are stored with every snapshot so a re-normalization can be
 * told apart from a content change.
 *
 * Rules (facets-2):
 * - Role: the board category and the title are both read. An explicit category
 *   (confidence >= 85) wins over the title; a language category ("PHP") only
 *   hints, so a title that says "Frontend" wins. Two roles of equal weight in
 *   one text give the leftmost at confidence 40 and a role_ambiguous warning.
 * - Seniority: explicit labels win over the title. Every level found is kept
 *   (a "Mid/Senior" listing is open to both), ordered by rank; the primary
 *   seniority is the LOWEST level (the entry bar).
 * - Work mode comes from work-mode labels and from work-mode words inside
 *   location texts ("Zdalnie", "Hybrydowo"). Every mode found is kept (a
 *   listing can be remote or hybrid); the primary work mode is the most
 *   remote one.
 * - A board category that names a technology rather than a role ("JavaScript")
 *   is not an unmapped label: it only failed to hint at a role.
 * - Contracts and technologies are lists in order of first appearance, one
 *   entry per term. Technologies are read from the technology labels and, at a
 *   lower confidence, from the title; aliases that are only valid in a
 *   technology field ("ts", "go", "c", "r", "rest") are never applied to the
 *   title and produce an ambiguous_alias_skipped warning instead.
 * - Locations: texts are split into places, "+N" extra-location markers are
 *   reported, known cities map to one canonical term ("Warsaw", "Warszawa"),
 *   the remote marker maps to the remote pseudo-location and an unknown place
 *   keeps its raw text with an unknown_city warning.
 * - Field confidence is 0-100, 0 when nothing was mapped; list fields report
 *   their lowest member. A label that matched nothing gives an
 *   unmapped_label warning.
 */
final class ListingFacetNormalizer implements NormalizesListingFacets
{
    public const NORMALIZER_VERSION = 'facets-2';

    private const TITLE_CONFIDENCE_CAP = 70;

    private const TITLE_TECHNOLOGY_CONFIDENCE_CAP = 60;

    private const PARTIAL_COVERAGE_PENALTY = 10;

    private const AMBIGUOUS_ROLE_CONFIDENCE = 40;

    private const EXPLICIT_CATEGORY_CONFIDENCE = 85;

    private const STRONG_TITLE_CONFIDENCE = 65;

    public function __construct(
        private readonly DictionarySource $dictionarySource,
        private readonly TextNormalizer $textNormalizer = new TextNormalizer,
    ) {}

    public function normalize(RawListingFacets $raw): NormalizedFacets
    {
        $dictionary = $this->dictionarySource->current();
        $matcher = new AliasMatcher($dictionary, $this->textNormalizer);
        $collector = new FacetCollector;
        $cleanTitle = $this->textNormalizer->stripTitleNoise($raw->title);

        $locationResult = $this->locations($raw, $dictionary, $matcher, $collector);

        [$role, $roleConfidence] = $this->role($raw, $cleanTitle, $dictionary, $matcher, $collector);
        [$seniorities, $seniorityConfidence] = $this->seniority($raw, $cleanTitle, $dictionary, $matcher, $collector);
        [$workModes, $workModeConfidence] = $this->workMode($raw, $locationResult['workModeMatches'], $matcher, $collector);
        [$contracts, $contractConfidence] = $this->contracts($raw, $dictionary, $matcher, $collector);
        [$technologies, $technologyConfidence] = $this->technologies($raw, $cleanTitle, $dictionary, $matcher, $collector);

        return new NormalizedFacets(
            normalizedTitle: $this->textNormalizer->forMatching($cleanTitle),
            role: $role,
            seniority: $seniorities[0] ?? null,
            workMode: $workModes[0] ?? null,
            contracts: $contracts,
            technologies: $technologies,
            locations: $locationResult['locations'],
            confidence: [
                NormalizedFacets::FIELD_ROLE => $roleConfidence,
                NormalizedFacets::FIELD_SENIORITY => $seniorityConfidence,
                NormalizedFacets::FIELD_WORK_MODE => $workModeConfidence,
                NormalizedFacets::FIELD_CONTRACT => $contractConfidence,
                NormalizedFacets::FIELD_TECHNOLOGY => $technologyConfidence,
                NormalizedFacets::FIELD_LOCATION => $locationResult['confidence'],
            ],
            evidence: $collector->allEvidence(),
            warnings: $collector->warnings(),
            dictionaryVersion: $dictionary->version,
            normalizerVersion: self::NORMALIZER_VERSION,
            seniorities: $seniorities,
            workModes: $workModes,
        );
    }

    /**
     * @return array{0: ?TermRef, 1: int}
     */
    private function role(RawListingFacets $raw, string $cleanTitle, Dictionary $dictionary, AliasMatcher $matcher, FacetCollector $collector): array
    {
        $field = NormalizedFacets::FIELD_ROLE;
        $category = [];

        if ($raw->boardCategory !== null && trim($raw->boardCategory) !== '') {
            $category = $this->scan($matcher, TaxonomyType::Role, $raw->boardCategory, MatchContext::BoardCategory, $raw, $field, $collector);

            if ($category === [] && $matcher->match(TaxonomyType::Technology, $raw->boardCategory, MatchContext::BoardCategory, $raw->sourceCode)->matches === []) {
                $collector->warn(NormalizationWarning::UNMAPPED_LABEL, $field, $raw->boardCategory);
            }
        }

        $title = $this->scan($matcher, TaxonomyType::Role, $cleanTitle, MatchContext::Title, $raw, $field, $collector, self::TITLE_CONFIDENCE_CAP);

        $categoryPick = $this->pickTop($category, $field, $collector);
        $titlePick = $this->pickTop($title, $field, $collector);

        if ($categoryPick !== null && $titlePick !== null) {
            if ($categoryPick['code'] === $titlePick['code']) {
                $chosen = $categoryPick['confidence'] >= $titlePick['confidence'] ? $categoryPick : $titlePick;
            } elseif ($categoryPick['confidence'] >= self::EXPLICIT_CATEGORY_CONFIDENCE) {
                $chosen = $categoryPick;

                if ($titlePick['confidence'] >= self::STRONG_TITLE_CONFIDENCE) {
                    $collector->warn(NormalizationWarning::ROLE_CATEGORY_TITLE_CONFLICT, $field, 'category '.$categoryPick['code'].', title '.$titlePick['code']);
                }
            } else {
                $chosen = $titlePick['confidence'] > $categoryPick['confidence'] ? $titlePick : $categoryPick;
            }
        } else {
            $chosen = $categoryPick ?? $titlePick;
        }

        if ($chosen === null) {
            $collector->warn(NormalizationWarning::ROLE_NOT_FOUND, $field, $raw->title);

            return [null, 0];
        }

        foreach ([...$category, ...$title] as $scanned) {
            if ($scanned->termCode() === $chosen['code']) {
                $collector->evidence($field, $scanned);
            }
        }

        return [$this->ref($dictionary, TaxonomyType::Role, $chosen['code']), $chosen['confidence']];
    }

    /**
     * @return array{0: list<TermRef>, 1: int}
     */
    private function seniority(RawListingFacets $raw, string $cleanTitle, Dictionary $dictionary, AliasMatcher $matcher, FacetCollector $collector): array
    {
        $field = NormalizedFacets::FIELD_SENIORITY;
        $fromLabels = [];

        foreach ($raw->seniorityLabels as $label) {
            $found = $this->scan($matcher, TaxonomyType::Seniority, $label, MatchContext::SeniorityLabel, $raw, $field, $collector);

            if ($found === [] && trim($label) !== '') {
                $collector->warn(NormalizationWarning::UNMAPPED_LABEL, $field, $label);
            }

            array_push($fromLabels, ...$found);
        }

        $scanned = $fromLabels !== []
            ? $fromLabels
            : $this->scan($matcher, TaxonomyType::Seniority, $cleanTitle, MatchContext::Title, $raw, $field, $collector, self::TITLE_CONFIDENCE_CAP);

        if ($scanned === []) {
            $collector->warn(NormalizationWarning::SENIORITY_NOT_FOUND, $field, $raw->title);

            return [[], 0];
        }

        $confidenceByCode = $this->confidenceByTerm($scanned);
        $codes = array_map(strval(...), array_keys($confidenceByCode));
        usort($codes, fn (string $left, string $right): int => $this->seniorityRank($dictionary, $left) <=> $this->seniorityRank($dictionary, $right));

        foreach ($scanned as $match) {
            $collector->evidence($field, $match);
        }

        return [
            array_map(fn (string $code): TermRef => $this->ref($dictionary, TaxonomyType::Seniority, $code), $codes),
            min($confidenceByCode),
        ];
    }

    /**
     * @param  list<ScannedMatch>  $locationWorkModes
     * @return array{0: list<WorkMode>, 1: int}
     */
    private function workMode(RawListingFacets $raw, array $locationWorkModes, AliasMatcher $matcher, FacetCollector $collector): array
    {
        $field = NormalizedFacets::FIELD_WORK_MODE;
        $scanned = [];

        foreach ($raw->workModeLabels as $label) {
            $found = $this->scan($matcher, TaxonomyType::WorkMode, $label, MatchContext::WorkModeLabel, $raw, $field, $collector);

            if ($found === [] && trim($label) !== '') {
                $collector->warn(NormalizationWarning::UNMAPPED_LABEL, $field, $label);
            }

            array_push($scanned, ...$found);
        }

        array_push($scanned, ...$locationWorkModes);

        foreach ($scanned as $match) {
            $collector->evidence($field, $match);
        }

        $confidenceByCode = $this->confidenceByTerm($scanned);
        $modes = [];

        foreach ([WorkMode::Remote, WorkMode::Hybrid, WorkMode::Onsite] as $mode) {
            if (isset($confidenceByCode[$mode->value])) {
                $modes[] = $mode;
            }
        }

        return [
            $modes,
            $modes === [] ? 0 : min(array_map(fn (WorkMode $mode): int => $confidenceByCode[$mode->value], $modes)),
        ];
    }

    /**
     * @return array{0: list<TermRef>, 1: int}
     */
    private function contracts(RawListingFacets $raw, Dictionary $dictionary, AliasMatcher $matcher, FacetCollector $collector): array
    {
        $field = NormalizedFacets::FIELD_CONTRACT;
        $scanned = [];

        foreach ($raw->contractLabels as $label) {
            $found = $this->scan($matcher, TaxonomyType::Contract, $label, MatchContext::ContractLabel, $raw, $field, $collector);

            if ($found === [] && trim($label) !== '') {
                $collector->warn(NormalizationWarning::UNMAPPED_LABEL, $field, $label);
            }

            array_push($scanned, ...$found);
        }

        foreach ($scanned as $match) {
            $collector->evidence($field, $match);
        }

        $confidenceByCode = $this->confidenceByTerm($scanned);
        $terms = array_map(
            fn (string $code): TermRef => $this->ref($dictionary, TaxonomyType::Contract, $code),
            array_keys($confidenceByCode),
        );

        return [$terms, $confidenceByCode === [] ? 0 : min($confidenceByCode)];
    }

    /**
     * @return array{0: list<NormalizedTechnology>, 1: int}
     */
    private function technologies(RawListingFacets $raw, string $cleanTitle, Dictionary $dictionary, AliasMatcher $matcher, FacetCollector $collector): array
    {
        $field = NormalizedFacets::FIELD_TECHNOLOGY;
        $technologies = [];

        $sources = [];

        foreach ($raw->technologyLabels as $label) {
            $sources[] = [$label, MatchContext::TechnologyField, 100];
        }

        $sources[] = [$cleanTitle, MatchContext::Title, self::TITLE_TECHNOLOGY_CONFIDENCE_CAP];

        foreach ($sources as [$label, $context, $cap]) {
            $found = $this->scan($matcher, TaxonomyType::Technology, $label, $context, $raw, $field, $collector, $cap);

            if ($found === [] && $context === MatchContext::TechnologyField && trim($label) !== '') {
                $collector->warn(NormalizationWarning::UNMAPPED_LABEL, $field, $label);
            }

            foreach ($found as $match) {
                $collector->evidence($field, $match);

                if (isset($technologies[$match->termCode()])) {
                    continue;
                }

                $technologies[$match->termCode()] = new NormalizedTechnology(
                    term: $this->ref($dictionary, TaxonomyType::Technology, $match->termCode()),
                    rawLabel: $label,
                    confidence: $match->confidence,
                    sourceField: $context->value,
                );
            }
        }

        $technologies = array_values($technologies);

        return [
            $technologies,
            $technologies === [] ? 0 : min(array_map(fn (NormalizedTechnology $technology): int => $technology->confidence, $technologies)),
        ];
    }

    /**
     * @return array{locations: list<NormalizedLocation>, workModeMatches: list<ScannedMatch>, confidence: int}
     */
    private function locations(RawListingFacets $raw, Dictionary $dictionary, AliasMatcher $matcher, FacetCollector $collector): array
    {
        $field = NormalizedFacets::FIELD_LOCATION;
        $locations = [];
        $workModeMatches = [];

        foreach ($raw->locationTexts as $text) {
            $text = (string) preg_replace_callback(
                '/\+\s*(\d+)(?:\s*(?:locations?|lokalizacj\p{L}*|miejsc\p{L}*))?/iu',
                function (array $found) use ($collector, $field, $text): string {
                    $collector->warn(NormalizationWarning::ADDITIONAL_LOCATIONS_HIDDEN, $field, '+'.$found[1].' in "'.$text.'"');

                    return ' ';
                },
                $text,
            );

            foreach ($this->splitPlaces($text) as $place) {
                if ($this->textNormalizer->forMatching($place) === '') {
                    continue;
                }

                $placeLocations = $this->scan($matcher, TaxonomyType::Location, $place, MatchContext::LocationText, $raw, $field, $collector);
                $placeWorkModes = $this->scan($matcher, TaxonomyType::WorkMode, $place, MatchContext::LocationText, $raw, NormalizedFacets::FIELD_WORK_MODE, $collector);

                array_push($workModeMatches, ...$placeWorkModes);

                if ($placeLocations === [] && $placeWorkModes !== []) {
                    continue;
                }

                if ($placeLocations === []) {
                    $collector->warn(NormalizationWarning::UNKNOWN_CITY, $field, $place);
                    $locations['unknown|'.$this->textNormalizer->forMatching($place)] ??= new NormalizedLocation(LocationKind::Unknown, $place, null, null, false, 0);

                    continue;
                }

                foreach ($placeLocations as $match) {
                    $term = $dictionary->term(TaxonomyType::Location, $match->termCode());
                    $kind = LocationKind::tryFrom((string) ($term?->meta['kind'] ?? '')) ?? LocationKind::City;
                    $country = $term?->meta['country'] ?? null;

                    $collector->evidence($field, $match);
                    $locations[$match->termCode()] ??= new NormalizedLocation(
                        kind: $kind,
                        rawText: $place,
                        term: $this->ref($dictionary, TaxonomyType::Location, $match->termCode()),
                        country: is_string($country) ? $country : null,
                        isRemote: $kind === LocationKind::Remote,
                        confidence: $match->confidence,
                    );
                }
            }
        }

        $locations = array_values($locations);
        $known = array_filter($locations, fn (NormalizedLocation $location): bool => $location->kind !== LocationKind::Unknown);

        return [
            'locations' => $locations,
            'workModeMatches' => $workModeMatches,
            'confidence' => $known !== []
                ? min(array_map(fn (NormalizedLocation $location): int => $location->confidence, $known))
                : 0,
        ];
    }

    /**
     * @return list<string>
     */
    private function splitPlaces(string $text): array
    {
        $parts = preg_split('/[,;·•|\/]|\s[-–—]\s/u', $text);

        return $parts === false ? [$text] : array_map(trim(...), $parts);
    }

    /**
     * @return list<ScannedMatch>
     */
    private function scan(AliasMatcher $matcher, TaxonomyType $type, string $label, MatchContext $context, RawListingFacets $raw, string $field, FacetCollector $collector, int $cap = 100): array
    {
        $result = $matcher->match($type, $label, $context, $raw->sourceCode);

        foreach ($result->skippedAliases as $skipped) {
            $collector->warn(NormalizationWarning::AMBIGUOUS_ALIAS_SKIPPED, $field, $skipped.' ('.$context->value.')');
        }

        return array_map(
            fn (AliasMatch $match): ScannedMatch => new ScannedMatch($match, $label, $context, $this->confidence($match, $context, $cap)),
            $result->matches,
        );
    }

    private function confidence(AliasMatch $match, MatchContext $context, int $cap): int
    {
        $base = $match->alias->confidence;

        if ($context === MatchContext::Title) {
            return min($base, $cap);
        }

        return max(1, $match->coversWholeLabel ? $base : $base - self::PARTIAL_COVERAGE_PENALTY);
    }

    /**
     * The highest confidence per term, terms in order of first appearance.
     *
     * @param  list<ScannedMatch>  $scanned
     * @return ($scanned is non-empty-list<ScannedMatch> ? non-empty-array<string, int> : array<string, int>)
     */
    private function confidenceByTerm(array $scanned): array
    {
        $byTerm = [];

        foreach ($scanned as $match) {
            $byTerm[$match->termCode()] = max($byTerm[$match->termCode()] ?? 0, $match->confidence);
        }

        return $byTerm;
    }

    /**
     * Picks the strongest term of one text. When several terms tie for the
     * top confidence the leftmost wins at a reduced confidence, with a warning.
     *
     * @param  list<ScannedMatch>  $scanned
     * @return array{code: string, confidence: int}|null
     */
    private function pickTop(array $scanned, string $field, FacetCollector $collector): ?array
    {
        if ($scanned === []) {
            return null;
        }

        $byTerm = $this->confidenceByTerm($scanned);
        $top = $this->highest($byTerm);
        $tied = array_keys(array_filter($byTerm, fn (int $confidence): bool => $confidence === $top));

        if (count($tied) === 1) {
            return ['code' => $tied[0], 'confidence' => $top];
        }

        $collector->warn(NormalizationWarning::ROLE_AMBIGUOUS, $field, implode(', ', $tied));

        foreach ($scanned as $match) {
            if (in_array($match->termCode(), $tied, true)) {
                return ['code' => $match->termCode(), 'confidence' => min($top, self::AMBIGUOUS_ROLE_CONFIDENCE)];
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $confidenceByTerm
     */
    private function highest(array $confidenceByTerm): int
    {
        return $confidenceByTerm === [] ? 0 : max($confidenceByTerm);
    }

    private function seniorityRank(Dictionary $dictionary, string $code): int
    {
        $rank = $dictionary->term(TaxonomyType::Seniority, $code)?->meta['rank'] ?? PHP_INT_MAX;

        return is_int($rank) ? $rank : PHP_INT_MAX;
    }

    private function ref(Dictionary $dictionary, TaxonomyType $type, string $code): TermRef
    {
        return new TermRef($type, $code, $dictionary->term($type, $code)->displayName ?? $code);
    }
}
