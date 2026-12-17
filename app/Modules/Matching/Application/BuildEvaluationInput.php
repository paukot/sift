<?php

namespace App\Modules\Matching\Application;

use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Matching\Domain\EvaluationInput;
use App\Modules\Matching\Domain\InputLocation;
use App\Modules\Matching\Domain\InputSalary;
use App\Modules\Matching\Domain\InputTerm;
use App\Modules\Matching\Domain\TermLevel;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;

/**
 * Turns the stored facts of one snapshot into the plain values the evaluator
 * reads. Term ids become canonical codes, a skill carries its taxonomy
 * ancestors (php-8 has php), and everything the snapshot does not say stays
 * `null`, so a preset's unknown policy decides, never a guessed default.
 *
 * Known gaps, deliberately left unknown: the office frequency is free text
 * without a parser, so the office days a week are always unknown.
 */
final readonly class BuildEvaluationInput
{
    public function __construct(private TaxonomyTermLookup $terms) {}

    public function __invoke(SnapshotFacts $facts): EvaluationInput
    {
        $ids = array_values(array_unique(array_filter([
            $facts->roleTermId,
            $facts->seniorityTermId,
            ...array_map(static fn ($term): string => $term->termId, $facts->terms),
            ...array_map(static fn ($salary): ?string => $salary->contractTermId, $facts->salaries),
        ])));

        $refs = $this->terms->termsByIds($ids);
        $ancestors = $this->terms->ancestorCodes($ids);

        $skills = [];
        $contractCodes = [];
        $seniorityCode = $facts->seniorityTermId === null ? null : ($refs[$facts->seniorityTermId]->code ?? null);
        $seniorityCodes = $seniorityCode === null ? [] : [$seniorityCode];
        $languageCodes = array_map(static fn (string $code): string => strtolower($code), $facts->languages);

        foreach ($facts->terms as $term) {
            $ref = $refs[$term->termId] ?? null;

            if ($ref === null) {
                continue;
            }

            if ($term->relation === TermRelation::Skill) {
                $skills[] = new InputTerm($ref->code, TermLevel::from($term->requirement->value), $ancestors[$term->termId] ?? []);
            }

            if ($term->relation === TermRelation::Contract) {
                $contractCodes[] = $ref->code;
            }

            if ($term->relation === TermRelation::Seniority && ! in_array($ref->code, $seniorityCodes, true)) {
                $seniorityCodes[] = $ref->code;
            }
        }

        $salaries = [];

        foreach ($facts->salaries as $salary) {
            $contractCode = $salary->contractTermId === null ? null : ($refs[$salary->contractTermId]->code ?? null);

            if ($contractCode !== null) {
                $contractCodes[] = $contractCode;
            }

            $salaries[] = new InputSalary(
                $salary->minMinor,
                $salary->maxMinor,
                $salary->currency,
                $salary->period->value,
                $salary->taxBasis->value,
                $contractCode,
            );
        }

        $languageCodes = array_values(array_unique($languageCodes));
        sort($languageCodes);
        $contractCodes = array_values(array_unique($contractCodes));
        sort($contractCodes);

        return new EvaluationInput(
            sourceCode: $facts->sourceCode,
            title: $facts->title,
            roleCode: $facts->roleTermId === null ? null : ($refs[$facts->roleTermId]->code ?? null),
            seniorityCode: $seniorityCode,
            workMode: $facts->workMode?->value,
            officeDaysPerWeek: null,
            locations: $this->locations($facts->locations),
            contractCodes: $contractCodes,
            salaries: $salaries,
            terms: $skills,
            languageCodes: $languageCodes,
            employerName: $facts->employerName,
            isAgency: $facts->employerIsAgency,
            publishedAt: $facts->publishedAt,
            firstSeenAt: $facts->firstSeenAt,
            seniorityCodes: $seniorityCodes,
            workModes: array_map(static fn ($mode): string => $mode->value, $facts->workModes),
        );
    }

    /**
     * A stored place counts when it names a country or is remote; a place with
     * neither says nothing the evaluator could use.
     *
     * @param  list<array<string, mixed>>  $stored
     * @return list<InputLocation>
     */
    private function locations(array $stored): array
    {
        $locations = [];

        foreach ($stored as $entry) {
            $country = $entry['country'] ?? null;
            $country = is_string($country) && $country !== '' ? $country : null;
            $remote = ($entry['remote'] ?? false) === true;

            if ($country === null && ! $remote) {
                continue;
            }

            $locations[] = new InputLocation($country, $remote);
        }

        return $locations;
    }
}
