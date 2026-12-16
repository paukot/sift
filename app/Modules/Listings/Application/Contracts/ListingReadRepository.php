<?php

namespace App\Modules\Listings\Application\Contracts;

use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\ListingInspectionPage;
use App\Modules\Listings\Application\Data\ListingPageCriteria;
use App\Modules\Listings\Application\Data\ListingStatusCounts;

/**
 * Read-side contract for browsing tracked listings and inspecting full snapshot
 * history, without exposing Eloquent models outside Listings.
 */
interface ListingReadRepository
{
    public function paginate(ListingPageCriteria $criteria, int $page, int $perPage): ListingInspectionPage;

    public function findDetail(string $listingId): ?ListingDetail;

    /**
     * @param  list<string>  $sourceIds
     * @param  list<string>  $excludedEmployerIds  employers whose listings are not counted
     * @return array<string, ListingStatusCounts>
     */
    public function countsBySource(array $sourceIds, array $excludedEmployerIds = []): array;
}
