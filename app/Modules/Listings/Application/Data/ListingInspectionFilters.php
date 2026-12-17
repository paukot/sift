<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingSortKey;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SortDirection;

/**
 * Public filter input to ListingInspectionQuery using canonical codes rather
 * than internal taxonomy term UUIDs.
 */
final readonly class ListingInspectionFilters
{
    /**
     * @param  list<string>  $sourceIdOrder  source ids in the order of their names, used to sort by source
     * @param  list<string>  $excludedEmployerIds  employers whose listings are left out
     * @param  string|null  $scoreOwnerId  the user whose match scores order and filter the page
     * @param  int|null  $minScore  only listings this user's presets match with at least this score
     */
    public function __construct(
        public ?string $sourceId = null,
        public ?LifecycleStatus $status = null,
        public ?string $search = null,
        public ?ListingWorkMode $workMode = null,
        public ?string $seniorityCode = null,
        public ?bool $hasSalary = null,
        public ListingSortKey $sort = ListingSortKey::Published,
        public SortDirection $direction = SortDirection::Desc,
        public array $sourceIdOrder = [],
        public array $excludedEmployerIds = [],
        public ?string $scoreOwnerId = null,
        public ?int $minScore = null,
    ) {}
}
