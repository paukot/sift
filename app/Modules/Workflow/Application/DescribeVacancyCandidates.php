<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Matching\Application\Contracts\FeedLinkReader;
use App\Modules\Matching\Application\Data\FeedBoard;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Data\VacancyCandidate;
use App\Modules\Workflow\Domain\JobStatus;

/**
 * What the user needs to add vacancies to their applications: each one's title,
 * employer, the boards it is listed on, where the user stands with it and
 * whether it can be marked as applied to. Read for many vacancies at once.
 */
final readonly class DescribeVacancyCandidates
{
    public function __construct(
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private FeedLinkReader $links,
        private JobStateRepository $states,
        private SourceCatalog $sources,
    ) {}

    /**
     * @param  list<string>  $clusterIds
     * @return array<string, VacancyCandidate> by cluster id, in the order given
     */
    public function __invoke(string $userId, array $clusterIds): array
    {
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

            $candidates[$clusterId] = new VacancyCandidate(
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
