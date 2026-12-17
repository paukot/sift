<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\ListingPageCriteria;
use App\Modules\Matching\Application\Contracts\FeedLinkReader;
use App\Modules\Matching\Application\Data\FeedBoard;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Data\VacancyCandidate;
use App\Modules\Workflow\Domain\JobStatus;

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
        private SnapshotFactsReader $snapshots,
        private FeedLinkReader $links,
        private JobStateRepository $states,
        private SourceCatalog $sources,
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

        $clusterIds = array_slice($clusterIds, 0, self::LIMIT);

        if ($clusterIds === []) {
            return [];
        }

        $representatives = $this->clusters->representativeListingIds($clusterIds);
        $members = $this->clusters->memberListingIdsByCluster($clusterIds);
        $facts = $this->snapshots->currentForListings(array_values($representatives));
        $links = $this->links->links(array_merge([], ...array_values($members)));
        $states = $this->states->ofClusters($userId, $clusterIds);
        $names = [];

        foreach ($this->sources->all() as $source) {
            $names[$source->code] = ($source->policy->terms->showSourceName ?? true) ? $source->name : 'Original listing';
        }

        $candidates = [];

        foreach ($clusterIds as $clusterId) {
            $vacancy = $facts[$representatives[$clusterId] ?? ''] ?? null;
            $status = isset($states[$clusterId]) ? $states[$clusterId]->status : JobStatus::New;
            $boards = [];

            foreach ($members[$clusterId] ?? [] as $listingId) {
                $link = $links[$listingId] ?? null;

                if ($link !== null) {
                    $boards[] = new FeedBoard($listingId, $names[$link['source']] ?? $link['source'], $link['isLive']);
                }
            }

            $isTrackable = $status->canMoveTo(JobStatus::Applied);

            $candidates[] = new VacancyCandidate(
                clusterId: $clusterId,
                title: $vacancy->title ?? '(No title)',
                company: $vacancy?->employerName,
                status: $status->value,
                boards: $boards,
                isTrackable: $isTrackable,
                reason: $isTrackable ? null : $this->reason($status),
            );
        }

        return $candidates;
    }

    private function reason(JobStatus $status): string
    {
        return match (true) {
            in_array($status, JobStatus::applicationStages(), true) => 'Already in your applications.',
            $status->isHolding() => 'It is '.$status->value.'. Restore it on its page first.',
            default => 'It cannot be marked as applied to from '.$status->value.'.',
        };
    }
}
