<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Data\CandidateQueueItemView;
use App\Modules\Deduplication\Application\Data\CandidateQueuePageView;
use App\Modules\Deduplication\Application\Data\CandidateSideView;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Application\Data\SnapshotSalaryFact;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Shared\Presentation\DisplayText;

/**
 * Keyset-paginated queue of open review-band deduplication candidates.
 */
final readonly class BrowseDuplicateCandidates
{
    public const DEFAULT_LIMIT = 25;

    public function __construct(
        private DedupCandidateRepository $candidates,
        private SnapshotFactsReader $snapshots,
        private ClusterRepository $clusters,
        private SourceCatalog $sources,
    ) {}

    public function __invoke(?string $cursor = null, int $limit = self::DEFAULT_LIMIT): CandidateQueuePageView
    {
        $page = $this->candidates->openReviewPage($cursor, $limit);

        if ($page->items === []) {
            return new CandidateQueuePageView([], null, $page->openCount);
        }

        $listingIds = [];

        foreach ($page->items as $item) {
            $listingIds[$item->leftListingId] = true;
            $listingIds[$item->rightListingId] = true;
        }

        $allIds = array_keys($listingIds);
        $factsByListing = $this->snapshots->currentForListings($allIds);
        $clustersByListing = $this->clusters->clusterIdsOfListings($allIds);

        $sourcesById = [];

        foreach ($this->sources->all() as $source) {
            $sourcesById[$source->id] = $source;
        }

        $items = [];

        foreach ($page->items as $record) {
            $leftFacts = $factsByListing[$record->leftListingId] ?? null;
            $rightFacts = $factsByListing[$record->rightListingId] ?? null;

            if ($leftFacts === null || $rightFacts === null) {
                continue;
            }

            $items[] = new CandidateQueueItemView(
                id: $record->id,
                score: $record->score,
                ruleVersion: $record->ruleVersion,
                agencyCapped: $record->agencyCapped,
                employerCompatibility: $record->employerCompatibility,
                createdAt: $record->createdAt,
                left: $this->side($leftFacts, $clustersByListing[$leftFacts->listingId] ?? null, $sourcesById[$leftFacts->sourceId] ?? null),
                right: $this->side($rightFacts, $clustersByListing[$rightFacts->listingId] ?? null, $sourcesById[$rightFacts->sourceId] ?? null),
            );
        }

        return new CandidateQueuePageView($items, $page->nextCursor, $page->openCount);
    }

    private function side(SnapshotFacts $facts, ?string $clusterId, ?SourceOverview $source): CandidateSideView
    {
        $salaries = array_map(static fn (SnapshotSalaryFact $salary): array => [
            'formatted' => DisplayText::salary(
                $salary->minMinor,
                $salary->maxMinor,
                $salary->currency,
                $salary->period->value,
                $salary->taxBasis->value,
            ),
            'contractLabel' => null,
            'isExplicit' => true,
        ], $facts->salaries);

        return new CandidateSideView(
            listingId: $facts->listingId,
            clusterId: $clusterId,
            title: $facts->title,
            employerName: $facts->employerName,
            employerIsAgency: $facts->employerIsAgency,
            sourceCode: $facts->sourceCode,
            sourceName: $source->name ?? $facts->sourceCode,
            showSourceName: $source->policy->terms->showSourceName ?? true,
            canonicalUrl: '',
            lifecycleStatus: $facts->lifecycleStatus->value,
            isLive: $facts->lifecycleStatus->isLive(),
            workMode: $facts->workMode?->value,
            locations: $facts->locations,
            salaries: $salaries,
            publishedAt: $facts->publishedAt,
            firstSeenAt: $facts->firstSeenAt,
            workflowStatus: 'new',
            noteCount: 0,
            tagCount: 0,
            followUpOn: null,
        );
    }
}
