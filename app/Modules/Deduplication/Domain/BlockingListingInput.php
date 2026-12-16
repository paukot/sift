<?php

namespace App\Modules\Deduplication\Domain;

final readonly class BlockingListingInput
{
    /**
     * @param  list<string>  $cities
     * @param  list<string>  $techTermIds
     * @param  list<BlockingSalaryInput>  $salaries
     */
    public function __construct(
        public ?string $employerName,
        public ?string $employerDomain,
        public string $title,
        public ?string $roleTermId,
        public array $cities,
        public bool $isRemote,
        public array $techTermIds,
        public ?string $descriptionHash,
        public ?int $publishedTimestamp,
        public array $salaries,
    ) {}
}
