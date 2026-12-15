<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;

/**
 * Public filter input to ListingInspectionQuery using canonical codes rather
 * than internal taxonomy term UUIDs.
 */
final readonly class ListingInspectionFilters
{
    public function __construct(
        public ?string $sourceId = null,
        public ?LifecycleStatus $status = null,
        public ?string $search = null,
        public ?ListingWorkMode $workMode = null,
        public ?string $seniorityCode = null,
        public ?bool $hasSalary = null,
    ) {}
}
