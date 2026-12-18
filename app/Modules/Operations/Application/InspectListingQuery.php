<?php

namespace App\Modules\Operations\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Data\ChangeEventDetail;
use App\Modules\Listings\Application\Data\ObservationDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\Data\SnapshotHistoryItem;
use App\Modules\Listings\Application\Data\SnapshotTermDetail;
use App\Modules\Listings\Application\Data\StatusEventDetail;
use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Matching\Application\Contracts\FeedMatchReader;
use App\Modules\Operations\Application\Data\ChangeEventView;
use App\Modules\Operations\Application\Data\CurrentSnapshotView;
use App\Modules\Operations\Application\Data\EmployerView;
use App\Modules\Operations\Application\Data\ListingDetailView;
use App\Modules\Operations\Application\Data\ListingSourceAttribution;
use App\Modules\Operations\Application\Data\ObservationView;
use App\Modules\Operations\Application\Data\SalaryView;
use App\Modules\Operations\Application\Data\SnapshotHistoryView;
use App\Modules\Operations\Application\Data\SnapshotTermView;
use App\Modules\Operations\Application\Data\StatusEventView;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Application\Data\VacancyCandidate;
use App\Modules\Workflow\Application\DescribeVacancyCandidates;
use App\Modules\Workflow\Application\FindAppliedVacancies;

/**
 * Loads one tracked listing and combines it with source attribution from the
 * source policy for Operations inspection.
 */
final readonly class InspectListingQuery
{
    public function __construct(
        private ListingDetailQuery $listings,
        private SourceCatalog $catalog,
        private BlockedEmployers $blocked,
        private FeedMatchReader $matches,
        private ClusterRepository $clusters,
        private DescribeVacancyCandidates $applications,
        private FindAppliedVacancies $applied,
    ) {}

    /**
     * @throws ListingNotFound
     */
    public function __invoke(string $listingId, ?string $viewerId = null): ListingDetailView
    {
        $detail = $this->listings->find($listingId) ?? throw ListingNotFound::withId($listingId);

        $source = $this->findSourceById($detail->sourceId);
        $terms = $source?->policy?->terms;

        $attribution = new ListingSourceAttribution(
            code: $source->code ?? 'unknown',
            name: $source->name ?? 'Unknown source',
            showSourceName: $terms->showSourceName ?? true,
            linkBackRequired: $terms->linkBackRequired ?? true,
        );

        $current = $detail->currentSnapshot;
        $currentView = null;
        $blockIds = $viewerId === null || $detail->employer === null ? [] : $this->blocked->blockIdsByEmployerId($viewerId);

        if ($current !== null) {
            $termsByRelation = [];

            foreach ($current->termsByRelation as $relation => $items) {
                $termsByRelation[$relation] = array_map(
                    static fn (SnapshotTermDetail $term): SnapshotTermView => new SnapshotTermView(
                        termId: $term->termId,
                        code: $term->code,
                        displayName: $term->displayName,
                        relation: $term->relation->value,
                        requirement: $term->requirement->value,
                        confidence: $term->confidence,
                        evidence: $term->evidence,
                    ),
                    $items,
                );
            }

            $currentView = new CurrentSnapshotView(
                id: $current->id,
                snapshotNumber: $current->snapshotNumber,
                observedAt: $current->observedAt,
                validFrom: $current->validFrom,
                validTo: $current->validTo,
                title: $current->title,
                normalizedTitle: $current->normalizedTitle,
                description: $current->description,
                roleName: $current->roleName,
                seniorityName: $current->seniorityName,
                workMode: $current->workMode?->value,
                officeFrequency: $current->officeFrequency,
                locations: $current->locations,
                languages: $current->languages,
                warnings: $current->warnings,
                adapterVersion: $current->adapterVersion,
                parserVersion: $current->parserVersion,
                normalizerVersion: $current->normalizerVersion,
                dictionaryVersion: $current->dictionaryVersion,
                hashVersion: $current->hashVersion,
                policyVersion: $current->policyVersion,
                contentHash: $current->contentHash,
                shortContentHash: $current->shortContentHash,
                salaryRanges: array_map(
                    static fn (SalaryRangeSummary $range): SalaryView => new SalaryView(
                        id: $range->id,
                        contractLabel: $range->contractLabel,
                        amountMinMinor: $range->amountMinMinor,
                        amountMaxMinor: $range->amountMaxMinor,
                        currency: $range->currency,
                        period: $range->period->value,
                        taxBasis: $range->taxBasis->value,
                        isExplicit: $range->isExplicit,
                    ),
                    $current->salaryRanges,
                ),
                termsByRelation: $termsByRelation,
                seniorityNames: $current->seniorityNames,
                workModes: array_map(static fn ($mode): string => $mode->value, $current->workModes),
            );
        }

        return new ListingDetailView(
            id: $detail->id,
            source: $attribution,
            externalId: $detail->externalId,
            canonicalUrl: $detail->canonicalUrl,
            lifecycleStatus: $detail->lifecycleStatus->value,
            missingRunCount: $detail->missingRunCount,
            firstSeenAt: $detail->firstSeenAt,
            lastSeenAt: $detail->lastSeenAt,
            lastCheckedAt: $detail->lastCheckedAt,
            lastDetailFetchedAt: $detail->lastDetailFetchedAt,
            publishedAt: $detail->publishedAt,
            expiresAt: $detail->expiresAt,
            removedAt: $detail->removedAt,
            reactivatedAt: $detail->reactivatedAt,
            employer: $detail->employer === null ? null : new EmployerView(
                id: $detail->employer->id,
                canonicalName: $detail->employer->canonicalName,
                domain: $detail->employer->domain,
                country: $detail->employer->country,
                isAgency: $detail->employer->isAgency,
                blockId: $blockIds[$detail->employer->id] ?? null,
            ),
            currentSnapshot: $currentView,
            snapshots: array_map(
                static fn (SnapshotHistoryItem $snapshot): SnapshotHistoryView => new SnapshotHistoryView(
                    id: $snapshot->id,
                    snapshotNumber: $snapshot->snapshotNumber,
                    observedAt: $snapshot->observedAt,
                    validFrom: $snapshot->validFrom,
                    validTo: $snapshot->validTo,
                    adapterVersion: $snapshot->adapterVersion,
                    parserVersion: $snapshot->parserVersion,
                    normalizerVersion: $snapshot->normalizerVersion,
                    dictionaryVersion: $snapshot->dictionaryVersion,
                    hashVersion: $snapshot->hashVersion,
                    policyVersion: $snapshot->policyVersion,
                    contentHash: $snapshot->contentHash,
                    shortContentHash: $snapshot->shortContentHash,
                    title: $snapshot->title,
                    isCurrent: $snapshot->isCurrent,
                    changes: array_map(
                        static fn (ChangeEventDetail $change): ChangeEventView => new ChangeEventView(
                            id: $change->id,
                            oldSnapshotId: $change->oldSnapshotId,
                            newSnapshotId: $change->newSnapshotId,
                            fieldCode: $change->fieldCode->value,
                            oldValue: $change->oldValue,
                            newValue: $change->newValue,
                            materiality: $change->materiality->value,
                            detectedAt: $change->detectedAt,
                        ),
                        $snapshot->changes,
                    ),
                ),
                $detail->snapshots,
            ),
            observations: array_map(
                static fn (ObservationDetail $observation): ObservationView => new ObservationView(
                    id: $observation->id,
                    runId: $observation->runId,
                    kind: $observation->kind->value,
                    result: $observation->result->value,
                    httpStatus: $observation->httpStatus,
                    availabilitySignal: $observation->availabilitySignal,
                    snapshotId: $observation->snapshotId,
                    shortContentHash: $observation->shortContentHash,
                    observedAt: $observation->observedAt,
                ),
                $detail->observations,
            ),
            statusEvents: array_map(
                static fn (StatusEventDetail $event): StatusEventView => new StatusEventView(
                    id: $event->id,
                    fromStatus: $event->fromStatus?->value,
                    toStatus: $event->toStatus->value,
                    reasonCode: $event->reasonCode,
                    runId: $event->runId,
                    occurredAt: $event->occurredAt,
                ),
                $detail->statusEvents,
            ),
            score: $viewerId === null ? null : $this->bestScore($detail->id, $viewerId),
            application: $viewerId === null ? null : $this->application($detail->id, $viewerId),
            isApplied: $viewerId !== null && $this->hasApplied($detail->id, $viewerId),
        );
    }

    private function bestScore(string $listingId, string $viewerId): ?int
    {
        $scores = [];

        foreach ($this->matches->currentMatches([$listingId]) as $clusterMatch) {
            if ($clusterMatch->ownerUserId === $viewerId) {
                $scores[] = $clusterMatch->match->score;
            }
        }

        return $scores === [] ? null : max($scores);
    }

    private function findSourceById(string $sourceId): ?SourceOverview
    {
        foreach ($this->catalog->all() as $source) {
            if ($source->id === $sourceId) {
                return $source;
            }
        }

        return null;
    }

    private function hasApplied(string $listingId, string $viewerId): bool
    {
        $clusterId = $this->clusters->clusterIdsOfListings([$listingId])[$listingId] ?? null;

        return $clusterId !== null && ($this->applied)($viewerId, [$clusterId]) !== [];
    }

    /**
     * Where the viewer stands with the vacancy this listing belongs to, for adding it to their applications.
     */
    private function application(string $listingId, string $viewerId): ?VacancyCandidate
    {
        $clusterId = $this->clusters->clusterIdsOfListings([$listingId])[$listingId] ?? null;

        return $clusterId === null ? null : (($this->applications)($viewerId, [$clusterId])[$clusterId] ?? null);
    }
}
