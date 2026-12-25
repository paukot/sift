<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Domain\BlockingListingInput;
use App\Modules\Deduplication\Domain\BlockingSalaryInput;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;

/**
 * Translates stored SnapshotFacts into pure BlockingListingInput for the
 * domain key builder.
 */
final readonly class BuildBlockingInput
{
    public function __invoke(SnapshotFacts $facts): BlockingListingInput
    {
        $cities = [];
        $isRemote = $facts->workMode === ListingWorkMode::Remote;

        foreach ($facts->locations as $location) {
            $city = $location['city'] ?? null;

            if (is_string($city) && trim($city) !== '') {
                $cities[] = $city;
            }

            if (($location['remote'] ?? false) === true) {
                $isRemote = true;
            }
        }

        $techTermIds = [];

        foreach ($facts->terms as $term) {
            if ($term->relation === TermRelation::Skill && $term->requirement !== TermRequirement::Excluded) {
                $techTermIds[] = $term->termId;
            }
        }

        $salaries = [];

        foreach ($facts->salaries as $salary) {
            $salaries[] = new BlockingSalaryInput(
                currency: $salary->currency,
                period: $salary->period->value,
                taxBasis: $salary->taxBasis->value,
                minMinor: $salary->minMinor,
                maxMinor: $salary->maxMinor,
            );
        }

        return new BlockingListingInput(
            employerName: $facts->employerMatchName ?? $facts->employerNormalizedName ?? $facts->employerName,
            employerDomain: $facts->employerDomain,
            title: $facts->normalizedTitle ?? $facts->title,
            roleTermId: $facts->roleTermId,
            cities: $cities,
            isRemote: $isRemote,
            techTermIds: $techTermIds,
            descriptionHash: $facts->descriptionHash,
            publishedTimestamp: $facts->publishedAt?->getTimestamp(),
            salaries: $salaries,
        );
    }
}
