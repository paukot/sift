<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Domain\SimilarityListingInput;
use App\Modules\Deduplication\Domain\SimilaritySalaryInput;
use App\Modules\Listings\Application\Data\SnapshotFacts;

/**
 * Translates stored SnapshotFacts and employer aliases into the pure input
 * structure required by PairSimilarity.
 */
final readonly class BuildSimilarityInput
{
    /**
     * @param  list<string>  $employerAliases
     */
    public function __invoke(SnapshotFacts $facts, array $employerAliases = []): SimilarityListingInput
    {
        $cities = [];
        $hasRemoteLocation = false;

        foreach ($facts->locations as $location) {
            $city = $location['city'] ?? null;

            if (is_string($city) && trim($city) !== '') {
                $cities[] = $city;
            }

            if (($location['remote'] ?? false) === true) {
                $hasRemoteLocation = true;
            }
        }

        $salaries = [];

        foreach ($facts->salaries as $salary) {
            $salaries[] = new SimilaritySalaryInput(
                currency: $salary->currency,
                period: $salary->period->value,
                taxBasis: $salary->taxBasis->value,
                contractTermId: $salary->contractTermId,
                minMinor: $salary->minMinor,
                maxMinor: $salary->maxMinor,
            );
        }

        return new SimilarityListingInput(
            listingId: $facts->listingId,
            employerId: $facts->employerId,
            employerName: $facts->employerName,
            employerNormalizedName: $facts->employerNormalizedName,
            employerAliases: $employerAliases,
            employerDomain: $facts->employerDomain,
            employerIsAgency: $facts->employerIsAgency,
            title: $facts->title,
            normalizedTitle: $facts->normalizedTitle,
            roleTermId: $facts->roleTermId,
            seniorityTermId: $facts->seniorityTermId,
            workMode: $facts->workMode?->value,
            cities: $cities,
            hasRemoteLocation: $hasRemoteLocation,
            descriptionHash: $facts->descriptionHash,
            salaries: $salaries,
            publishedTimestamp: $facts->publishedAt?->getTimestamp(),
            employerMatchName: $facts->employerMatchName,
        );
    }
}
