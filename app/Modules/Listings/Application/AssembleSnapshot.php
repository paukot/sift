<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Data\ContentFingerprint;
use App\Modules\Listings\Application\Data\NewSalaryRange;
use App\Modules\Listings\Application\Data\NewSnapshot;
use App\Modules\Listings\Application\Data\NewSnapshotTerm;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\ObservedListing;
use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns an observed listing into the rows of a snapshot. Term ids come from the
 * Taxonomy lookup, which never creates a term: a code the dictionary tables do
 * not hold (for example before `taxonomy:sync` ran) is kept under
 * `source_attributes.unmapped_terms` and reported as an
 * `unmapped_term` warning (field: the term type, detail: the code), and the snapshot is written without
 * that link. Human languages have no dictionary terms yet, so an unmapped
 * language is only kept in the snapshot's `languages` column, without warning.
 */
final readonly class AssembleSnapshot
{
    public function __construct(private TaxonomyTermLookup $terms) {}

    public function __invoke(
        ObservedListing $listing,
        ContentFingerprint $fingerprint,
        string $listingId,
        int $snapshotNumber,
        ?string $employerId,
        ObservationContext $context,
        DateTimeImmutable $validFrom,
    ): NewSnapshot {
        $contractCodes = $this->contractCodes($listing);
        $technologyCodes = array_values(array_unique(array_map(fn ($technology): string => $technology->code, $listing->technologies)));
        $locationCodes = array_values(array_unique(array_filter(array_map(fn ($location): ?string => $location->termCode, $listing->locations))));
        $languageCodes = $this->sorted($listing->languageCodes);

        $roleIds = $this->idsFor(TaxonomyType::Role, $listing->roleCode === null ? [] : [$listing->roleCode]);
        $seniorityCodes = $listing->allSeniorityCodes();
        $seniorityIds = $this->idsFor(TaxonomyType::Seniority, $seniorityCodes);
        $contractIds = $this->idsFor(TaxonomyType::Contract, $contractCodes);
        $technologyIds = $this->idsFor(TaxonomyType::Technology, $technologyCodes);
        $locationIds = $this->idsFor(TaxonomyType::Location, $locationCodes);
        $languageIds = $this->idsFor(TaxonomyType::Language, $languageCodes);

        $terms = [];
        $this->addTerm($terms, $roleIds[$listing->roleCode ?? ''] ?? null, TermRelation::Role, TermRequirement::Mentioned, $listing->fieldConfidence['role'] ?? 100, ['code' => $listing->roleCode]);
        foreach ($seniorityCodes as $code) {
            $this->addTerm($terms, $seniorityIds[$code] ?? null, TermRelation::Seniority, TermRequirement::Mentioned, $listing->fieldConfidence['seniority'] ?? 100, ['code' => $code, 'primary' => $code === $listing->seniorityCode]);
        }

        foreach ($contractCodes as $code) {
            $this->addTerm($terms, $contractIds[$code] ?? null, TermRelation::Contract, TermRequirement::Mentioned, $listing->fieldConfidence['contract'] ?? 100, ['code' => $code]);
        }

        foreach ($listing->technologies as $technology) {
            $this->addTerm(
                $terms,
                $technologyIds[$technology->code] ?? null,
                TermRelation::Skill,
                $technology->requirement,
                $technology->confidence,
                [...$technology->evidence, 'raw' => $technology->rawLabel, 'field' => $technology->sourceField],
            );
        }

        foreach ($listing->locations as $location) {
            $this->addTerm(
                $terms,
                $location->termCode === null ? null : ($locationIds[$location->termCode] ?? null),
                TermRelation::Location,
                TermRequirement::Mentioned,
                $listing->fieldConfidence['location'] ?? 100,
                ['raw' => $location->rawText, 'kind' => $location->kind],
            );
        }

        foreach ($languageCodes as $code) {
            $this->addTerm($terms, $languageIds[$code] ?? null, TermRelation::Language, TermRequirement::Mentioned, 100, ['code' => $code]);
        }

        $unmapped = $this->unmapped([
            [TaxonomyType::Role, $listing->roleCode === null ? [] : [$listing->roleCode], $roleIds],
            [TaxonomyType::Seniority, $seniorityCodes, $seniorityIds],
            [TaxonomyType::Contract, $contractCodes, $contractIds],
            [TaxonomyType::Technology, $technologyCodes, $technologyIds],
            [TaxonomyType::Location, $locationCodes, $locationIds],
        ]);

        $sourceAttributes = $listing->sourceAttributes;

        if ($listing->provenance !== null) {
            $sourceAttributes['_provenance'] = [
                'url' => $listing->provenance->url,
                'acquired_at' => $listing->provenance->acquiredAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            ];
        }

        if ($unmapped !== []) {
            $sourceAttributes['unmapped_terms'] = $unmapped;
        }

        $warnings = array_map(fn (array $term): array => ['code' => 'unmapped_term', 'field' => $term['type'], 'detail' => $term['code']], $unmapped);

        return new NewSnapshot(
            listingId: $listingId,
            snapshotNumber: $snapshotNumber,
            observedAt: $context->observedAt,
            validFrom: $validFrom,
            versions: $listing->versions,
            hashVersion: $fingerprint->hashVersion,
            contentHash: $fingerprint->hash,
            title: $listing->title,
            normalizedTitle: $listing->normalizedTitle,
            description: $listing->description,
            descriptionHash: $this->descriptionHash($fingerprint),
            employerId: $employerId,
            roleTermId: $roleIds[$listing->roleCode ?? ''] ?? null,
            seniorityTermId: $seniorityIds[$listing->seniorityCode ?? ''] ?? null,
            workMode: $listing->workMode,
            publishedAt: $listing->publishedAt,
            expiresAt: $listing->expiresAt,
            locations: array_map(fn ($location): array => $location->toArray(), $listing->locations),
            languages: $languageCodes,
            sourceAttributes: $sourceAttributes,
            fieldConfidence: $listing->fieldConfidence,
            warnings: [...$listing->warnings, ...$warnings],
            canonicalContent: $fingerprint->payload,
            salaries: array_map(fn ($salary): NewSalaryRange => new NewSalaryRange(
                contractTermId: $salary->contractCode === null ? null : ($contractIds[$salary->contractCode] ?? null),
                contractLabel: $salary->contractLabel,
                minMinor: $salary->minMinor,
                maxMinor: $salary->maxMinor,
                currency: $salary->currency,
                period: $salary->period,
                taxBasis: $salary->taxBasis,
                isExplicit: $salary->isExplicit,
            ), $listing->salaries),
            terms: $terms,
            rawRecordId: $listing->rawRecordId,
            workModes: $listing->allWorkModes(),
            officeDaysPerWeek: $listing->officeDaysPerWeek,
        );
    }

    private function descriptionHash(ContentFingerprint $fingerprint): ?string
    {
        $hash = $fingerprint->payload['description_hash'] ?? null;

        return is_string($hash) ? $hash : null;
    }

    /**
     * @return list<string>
     */
    private function contractCodes(ObservedListing $listing): array
    {
        $codes = $listing->contractCodes;

        foreach ($listing->salaries as $salary) {
            if ($salary->contractCode !== null) {
                $codes[] = $salary->contractCode;
            }
        }

        return $this->sorted($codes);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values, SORT_STRING);

        return $values;
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    private function idsFor(TaxonomyType $type, array $codes): array
    {
        return $codes === [] ? [] : $this->terms->termIds($type, $codes);
    }

    /**
     * @param  list<NewSnapshotTerm>  $terms
     * @param  array<string, mixed>  $evidence
     */
    private function addTerm(array &$terms, ?string $termId, TermRelation $relation, TermRequirement $requirement, int $confidence, array $evidence): void
    {
        if ($termId === null) {
            return;
        }

        foreach ($terms as $existing) {
            if ($existing->termId === $termId && $existing->relation === $relation) {
                return;
            }
        }

        $terms[] = new NewSnapshotTerm($termId, $relation, $requirement, max(0, min(100, $confidence)), $evidence);
    }

    /**
     * @param  list<array{0: TaxonomyType, 1: list<string>, 2: array<string, string>}>  $lookups
     * @return list<array{type: string, code: string}>
     */
    private function unmapped(array $lookups): array
    {
        $unmapped = [];

        foreach ($lookups as [$type, $codes, $ids]) {
            foreach ($codes as $code) {
                if (! isset($ids[$code])) {
                    $unmapped[] = ['type' => $type->value, 'code' => $code];
                }
            }
        }

        return $unmapped;
    }
}
