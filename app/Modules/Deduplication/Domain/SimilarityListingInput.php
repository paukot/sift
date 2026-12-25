<?php

namespace App\Modules\Deduplication\Domain;

final readonly class SimilarityListingInput
{
    /**
     * @param  list<string>  $employerAliases  normalized alias strings for this employer
     * @param  list<string>  $cities  normalized or raw city names
     * @param  list<SimilaritySalaryInput>  $salaries
     */
    public function __construct(
        public string $listingId,
        public ?string $employerId,
        public ?string $employerName,
        public ?string $employerNormalizedName,
        public array $employerAliases,
        public ?string $employerDomain,
        public ?bool $employerIsAgency,
        public string $title,
        public ?string $normalizedTitle,
        public ?string $roleTermId,
        public ?string $seniorityTermId,
        public ?string $workMode,
        public array $cities,
        public bool $hasRemoteLocation,
        public ?string $descriptionHash,
        public array $salaries,
        public ?int $publishedTimestamp,
        public ?string $employerMatchName = null,
    ) {}
}
