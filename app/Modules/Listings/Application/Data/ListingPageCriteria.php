<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;

/**
 * Repository query criteria with taxonomy codes already resolved to term UUIDs.
 */
final readonly class ListingPageCriteria
{
    public function __construct(
        public ?string $sourceId = null,
        public ?LifecycleStatus $status = null,
        public ?string $search = null,
        public ?ListingWorkMode $workMode = null,
        public ?string $seniorityTermId = null,
        public ?bool $hasSalary = null,
    ) {}
}
