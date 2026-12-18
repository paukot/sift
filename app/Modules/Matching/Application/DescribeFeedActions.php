<?php

namespace App\Modules\Matching\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Matching\Application\Contracts\FeedLinkReader;
use App\Modules\Matching\Application\Data\FeedBoard;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Application\Data\FeedRowActions;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Domain\JobStatus;

/**
 * The quick actions of a page of the feed: the status moves each vacancy
 * allows, the boards it is listed on and the user's application to it, read
 * for the whole page at once.
 */
final readonly class DescribeFeedActions
{
    private const QUICK_MOVES = [JobStatus::Saved, JobStatus::Shortlisted, JobStatus::Applied, JobStatus::Dismissed];

    public function __construct(
        private ClusterRepository $clusters,
        private FeedLinkReader $links,
        private JobStateRepository $states,
    ) {}

    /**
     * @param  list<FeedItem>  $items
     * @param  list<SourceOverview>  $sources
     * @return array<string, FeedRowActions> by cluster id
     */
    public function __invoke(string $userId, array $items, array $sources): array
    {
        $names = [];

        foreach ($sources as $source) {
            $names[$source->code] = ($source->policy->terms->showSourceName ?? true) ? $source->name : 'Original listing';
        }

        $clusterIds = array_map(static fn (FeedItem $item): string => $item->clusterId, $items);
        $members = $this->clusters->memberListingIdsByCluster($clusterIds);
        $states = $this->states->ofClusters($userId, $clusterIds);
        $links = $this->links->links(array_merge([], ...array_values($members)));
        $actions = [];

        foreach ($items as $item) {
            $status = JobStatus::from($item->workflowStatus);
            $boards = [];

            foreach ($members[$item->clusterId] ?? [] as $listingId) {
                $link = $links[$listingId] ?? null;

                if ($link !== null) {
                    $boards[] = new FeedBoard($listingId, $names[$link['source']] ?? $link['source'], $link['isLive']);
                }
            }

            $representative = $links[$item->representativeListingId] ?? null;
            $isListed = $representative !== null && $representative['isLive'];
            $state = $states[$item->clusterId] ?? null;
            $appliedVia = null;

            foreach ($boards as $board) {
                if ($board->listingId === $state?->appliedListingId) {
                    $appliedVia = $board->sourceName;
                }
            }

            $actions[$item->clusterId] = new FeedRowActions(
                moves: array_values(array_map(
                    static fn (JobStatus $move): string => $move->value,
                    array_filter(self::QUICK_MOVES, $status->canMoveTo(...)),
                )),
                boards: $boards,
                url: $isListed ? $representative['url'] : null,
                boardName: $isListed ? $names[$representative['source']] ?? $representative['source'] : null,
                appliedOn: $state?->appliedAt?->format('Y-m-d'),
                appliedVia: $appliedVia,
                isApplied: $status->isApplicationStage() || $state?->hasApplied() === true,
            );
        }

        return $actions;
    }
}
