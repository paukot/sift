<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Data\ListingPageCriteria;
use App\Modules\Workflow\Application\Data\VacancyCandidate;

/**
 * Looks for fetched vacancies by title or company, among everything Sift has
 * collected and not only the user's feed, so one that matched no preset can
 * still be added as an application. Several listings of one vacancy are one
 * result. It only reads.
 */
final readonly class FindFetchedVacancies
{
    public const MIN_LENGTH = 2;

    public const LIMIT = 8;

    private const LISTINGS_READ = 30;

    public function __construct(
        private ListingReadRepository $listings,
        private ClusterRepository $clusters,
        private DescribeVacancyCandidates $describe,
    ) {}

    /**
     * @return list<VacancyCandidate> latest seen first
     */
    public function __invoke(string $userId, string $text): array
    {
        $text = trim($text);

        if (mb_strlen($text) < self::MIN_LENGTH) {
            return [];
        }

        $found = array_map(
            static fn ($listing): string => $listing->id,
            $this->listings->paginate(new ListingPageCriteria(search: $text), 1, self::LISTINGS_READ)->items,
        );
        $clusterIdsByListing = $this->clusters->clusterIdsOfListings($found);
        $clusterIds = [];

        foreach ($found as $listingId) {
            $clusterId = $clusterIdsByListing[$listingId] ?? null;

            if ($clusterId !== null && ! in_array($clusterId, $clusterIds, true)) {
                $clusterIds[] = $clusterId;
            }
        }

        return array_values(($this->describe)($userId, array_slice($clusterIds, 0, self::LIMIT)));
    }
}
