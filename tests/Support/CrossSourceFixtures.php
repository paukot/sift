<?php

namespace Tests\Support;

use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Application\Data\ContentVersions;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\ObservedListing;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Application\EmployerNameNormalizer;
use App\Modules\Listings\Application\RecordListingObservation;
use App\Modules\Listings\Domain\EmployerLegalForm;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Domain\TermRequirement;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\EmployerAlias;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Modules\Taxonomy\Domain\TextNormalizer;
use DateTimeImmutable;

/**
 * Loads synthetic cross-source fixtures under tests/Fixtures/CrossSource and
 * records them through RecordListingObservation with zero network calls.
 */
final class CrossSourceFixtures
{
    /**
     * @return list<array{listingId: string, snapshotId: string, sourceCode: string}>
     */
    public static function recordFixture(string $filename, ?RecordListingObservation $recorder = null): array
    {
        $path = base_path('tests/Fixtures/CrossSource/'.$filename);
        $raw = file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
        $entries = is_array($decoded) && is_array($decoded['listings'] ?? null) ? $decoded['listings'] : [];

        $recorder ??= app(RecordListingObservation::class);
        $employerNormalizer = app(EmployerNameNormalizer::class);
        $textNormalizer = app(TextNormalizer::class);
        $recorded = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $sourceCode = (string) $entry['sourceCode'];
            $source = Source::query()->where('code', $sourceCode)->first()
                ?? Source::factory()->create(['code' => $sourceCode, 'name' => $sourceCode]);
            $policy = SourcePolicyRecord::query()->where('source_id', $source->id)->first()
                ?? SourcePolicyRecord::factory()->create(['source_id' => $source->id]);
            $run = IngestionRunRecord::factory()->create([
                'source_id' => $source->id,
                'source_policy_id' => $policy->id,
            ]);

            if (is_string($entry['employerAliasFor'] ?? null) && is_string($entry['employerName'] ?? null)) {
                $canonical = $entry['employerAliasFor'];
                $normalizedCanonical = $employerNormalizer->normalize($canonical);
                $employer = Employer::query()->firstOrCreate(
                    ['normalized_name' => $normalizedCanonical],
                    ['canonical_name' => $canonical, 'match_name' => (new EmployerLegalForm)->matchName($normalizedCanonical), 'is_agency' => false],
                );
                $aliasName = $entry['employerName'];
                EmployerAlias::query()->firstOrCreate(
                    ['source_id' => $source->id, 'normalized_alias' => $employerNormalizer->normalize($aliasName)],
                    [
                        'employer_id' => $employer->id,
                        'alias' => $aliasName,
                        'confidence' => 100,
                        'verified_by_user' => true,
                    ],
                );
            }

            $technologies = [];

            foreach (is_array($entry['skills'] ?? null) ? $entry['skills'] : [] as $skill) {
                if (! is_array($skill)) {
                    continue;
                }

                $code = (string) $skill['code'];
                $technologies[] = new ObservedTechnology(
                    code: $code,
                    rawLabel: strtoupper($code),
                    confidence: 95,
                    requirement: TermRequirement::from((string) ($skill['requirement'] ?? 'required')),
                );
            }

            $salaries = [];
            $contractCodes = [];

            foreach (is_array($entry['salaries'] ?? null) ? $entry['salaries'] : [] as $salary) {
                if (! is_array($salary)) {
                    continue;
                }

                $contract = is_string($salary['contract'] ?? null) ? $salary['contract'] : null;

                if ($contract !== null) {
                    $contractCodes[] = $contract;
                }

                $salaries[] = new ObservedSalary(
                    minMinor: is_int($salary['amountMinMinor'] ?? null) ? $salary['amountMinMinor'] : null,
                    maxMinor: is_int($salary['amountMaxMinor'] ?? null) ? $salary['amountMaxMinor'] : null,
                    currency: (string) $salary['currency'],
                    period: SalaryPeriod::from((string) $salary['period']),
                    taxBasis: TaxBasis::from((string) $salary['taxBasis']),
                    isExplicit: (bool) ($salary['isExplicit'] ?? true),
                    contractCode: $contract,
                );
            }

            $locations = [];

            foreach (is_array($entry['locations'] ?? null) ? $entry['locations'] : [] as $loc) {
                if (! is_array($loc)) {
                    continue;
                }

                $rawLoc = (string) ($loc['raw'] ?? '');
                $city = is_string($loc['city'] ?? null) ? $loc['city'] : null;

                $locations[] = new ObservedLocation(
                    kind: (string) ($loc['kind'] ?? 'city'),
                    rawText: $rawLoc,
                    termCode: $city === null ? null : $textNormalizer->forMatching($city),
                    country: is_string($loc['country'] ?? null) ? $loc['country'] : null,
                    isRemote: (bool) ($loc['remote'] ?? false),
                );
            }

            $publishedAt = is_string($entry['publishedAt'] ?? null) ? new DateTimeImmutable($entry['publishedAt']) : null;
            $observedAt = $publishedAt ?? new DateTimeImmutable('2026-12-11 12:00:00+00');
            $title = (string) $entry['title'];

            $observed = new ObservedListing(
                sourceId: $source->id,
                externalId: (string) $entry['externalId'],
                canonicalUrl: (string) $entry['canonicalUrl'],
                title: $title,
                normalizedTitle: $textNormalizer->forTitle($title),
                versions: new ContentVersions('1.0.0', '1.0.0', 'facets-1', 'core-3', $policy->version),
                employerName: is_string($entry['employerName'] ?? null) ? $entry['employerName'] : null,
                roleCode: is_string($entry['role'] ?? null) ? $entry['role'] : null,
                seniorityCode: is_string($entry['seniority'] ?? null) ? $entry['seniority'] : null,
                workMode: is_string($entry['workMode'] ?? null) ? ListingWorkMode::from($entry['workMode']) : null,
                locations: $locations,
                contractCodes: array_values(array_unique($contractCodes)),
                technologies: $technologies,
                languageCodes: ['en'],
                salaries: $salaries,
                publishedAt: $publishedAt,
                descriptionHash: is_string($entry['descriptionHash'] ?? null) ? $entry['descriptionHash'] : null,
            );

            $result = $recorder($observed, new ObservationContext(
                runId: $run->id,
                kind: ObservationKind::Detail,
                observedAt: $observedAt,
                httpStatus: 200,
            ));

            $recorded[] = [
                'listingId' => $result->listingId,
                'snapshotId' => (string) $result->snapshotId,
                'sourceCode' => $sourceCode,
            ];
        }

        return $recorded;
    }
}
