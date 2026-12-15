<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Data\ChangeEventDetail;
use App\Modules\Listings\Application\Data\CurrentSnapshotDetail;
use App\Modules\Listings\Application\Data\EmployerSummary;
use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\ListingInspectionPage;
use App\Modules\Listings\Application\Data\ListingPageCriteria;
use App\Modules\Listings\Application\Data\ListingStatusCounts;
use App\Modules\Listings\Application\Data\ListingSummary;
use App\Modules\Listings\Application\Data\ObservationDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\Data\SnapshotHistoryItem;
use App\Modules\Listings\Application\Data\SnapshotTermDetail;
use App\Modules\Listings\Application\Data\StatusEventDetail;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Listings\Infrastructure\Models\SourceStatusEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class EloquentListingReadRepository implements ListingReadRepository
{
    private const RECENT_OBSERVATION_LIMIT = 100;

    private const SHORT_HASH_LENGTH = 12;

    public function paginate(ListingPageCriteria $criteria, int $page, int $perPage): ListingInspectionPage
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        $query = SourceListing::query()
            ->with(['employer', 'currentSnapshot.salaryRanges'])
            ->withCount('snapshots');

        $this->applyCriteria($query, $criteria);

        $records = $query
            ->orderByDesc('last_seen_at')
            ->orderBy('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get();

        $hasMore = $records->count() > $perPage;
        $slice = $records->take($perPage)->values();

        return new ListingInspectionPage(
            items: array_values($slice->map($this->toSummary(...))->all()),
            page: $page,
            perPage: $perPage,
            hasMore: $hasMore,
        );
    }

    public function findDetail(string $listingId): ?ListingDetail
    {
        $listing = SourceListing::query()
            ->with(['employer', 'currentSnapshot.salaryRanges', 'currentSnapshot.terms', 'snapshots'])
            ->find($listingId);

        if ($listing === null) {
            return null;
        }

        $changesBySnapshot = $this->loadChangesBySnapshot($listingId);
        $observations = $this->loadRecentObservations($listingId);
        $statusEvents = $this->loadStatusEvents($listingId);

        /** @var Collection<int, ListingSnapshot> $snapshotsOrdered */
        $snapshotsOrdered = $listing->snapshots->sortByDesc('snapshot_number')->values();

        $snapshotHistory = [];

        foreach ($snapshotsOrdered as $snapshot) {
            $snapshotHistory[] = new SnapshotHistoryItem(
                id: $snapshot->id,
                snapshotNumber: $snapshot->snapshot_number,
                observedAt: $snapshot->observed_at->toDateTimeImmutable(),
                validFrom: $snapshot->valid_from->toDateTimeImmutable(),
                validTo: $snapshot->valid_to?->toDateTimeImmutable(),
                adapterVersion: $snapshot->adapter_version,
                parserVersion: $snapshot->parser_version,
                normalizerVersion: $snapshot->normalizer_version,
                dictionaryVersion: $snapshot->dictionary_version,
                hashVersion: $snapshot->hash_version,
                policyVersion: $snapshot->policy_version,
                contentHash: $snapshot->content_hash,
                shortContentHash: substr($snapshot->content_hash, 0, self::SHORT_HASH_LENGTH),
                title: $snapshot->title,
                isCurrent: $snapshot->id === $listing->current_snapshot_id,
                changes: $changesBySnapshot[$snapshot->id] ?? [],
            );
        }

        $employer = $listing->employer === null ? null : new EmployerSummary(
            id: $listing->employer->id,
            canonicalName: $listing->employer->canonical_name,
            domain: $listing->employer->domain,
            country: $listing->employer->country,
            isAgency: $listing->employer->is_agency,
        );

        $current = $listing->currentSnapshot;

        return new ListingDetail(
            id: $listing->id,
            sourceId: $listing->source_id,
            externalId: $listing->external_id,
            canonicalUrl: $listing->canonical_url,
            lifecycleStatus: $listing->lifecycle_status,
            missingRunCount: $listing->missing_run_count,
            firstSeenAt: $listing->first_seen_at->toDateTimeImmutable(),
            lastSeenAt: $listing->last_seen_at->toDateTimeImmutable(),
            lastCheckedAt: $listing->last_checked_at?->toDateTimeImmutable(),
            lastDetailFetchedAt: $listing->last_detail_fetched_at?->toDateTimeImmutable(),
            publishedAt: $listing->published_at?->toDateTimeImmutable(),
            expiresAt: $listing->expires_at?->toDateTimeImmutable(),
            removedAt: $listing->removed_at?->toDateTimeImmutable(),
            reactivatedAt: $listing->reactivated_at?->toDateTimeImmutable(),
            employer: $employer,
            currentSnapshot: $current === null ? null : $this->toCurrentSnapshot($current),
            snapshots: $snapshotHistory,
            observations: $observations,
            statusEvents: $statusEvents,
        );
    }

    public function countsBySource(array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $rows = SourceListing::query()
            ->whereIn('source_id', $sourceIds)
            ->groupBy('source_id', 'lifecycle_status')
            ->selectRaw('source_id, lifecycle_status, count(*) as total')
            ->toBase()
            ->get();

        /** @var array<string, array{active: int, stale: int, removed: int}> $tally */
        $tally = [];

        foreach ($sourceIds as $sourceId) {
            $tally[$sourceId] = ['active' => 0, 'stale' => 0, 'removed' => 0];
        }

        foreach ($rows as $row) {
            $sourceId = (string) $row->source_id;
            $status = (string) $row->lifecycle_status;
            $count = (int) $row->total;

            if (isset($tally[$sourceId][$status])) {
                $tally[$sourceId][$status] = $count;
            }
        }

        $result = [];

        foreach ($tally as $sourceId => $parts) {
            $result[$sourceId] = new ListingStatusCounts(
                total: $parts['active'] + $parts['stale'] + $parts['removed'],
                active: $parts['active'],
                stale: $parts['stale'],
                removed: $parts['removed'],
            );
        }

        return $result;
    }

    /**
     * @param  Builder<SourceListing>  $query
     */
    private function applyCriteria(Builder $query, ListingPageCriteria $criteria): void
    {
        if ($criteria->sourceId !== null) {
            $query->where('source_id', $criteria->sourceId);
        }

        if ($criteria->status !== null) {
            $query->where('lifecycle_status', $criteria->status->value);
        }

        if ($criteria->workMode !== null) {
            $workMode = $criteria->workMode->value;
            $query->whereHas('currentSnapshot', static function (Builder $snapshot) use ($workMode): void {
                $snapshot->where('work_mode', $workMode);
            });
        }

        if ($criteria->seniorityTermId !== null) {
            $seniorityId = $criteria->seniorityTermId;
            $query->whereHas('currentSnapshot', static function (Builder $snapshot) use ($seniorityId): void {
                $snapshot->where('seniority_term_id', $seniorityId);
            });
        }

        if ($criteria->hasSalary === true) {
            $query->whereHas('currentSnapshot.salaryRanges');
        } elseif ($criteria->hasSalary === false) {
            $query->whereDoesntHave('currentSnapshot.salaryRanges');
        }

        if ($criteria->search !== null && trim($criteria->search) !== '') {
            $needle = mb_strtolower(trim($criteria->search));
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $needle);
            $pattern = '%'.$escaped.'%';

            $query->where(static function (Builder $outer) use ($pattern): void {
                $outer
                    ->whereHas('currentSnapshot', static function (Builder $snapshot) use ($pattern): void {
                        $snapshot->whereRaw("normalized_title ILIKE ? ESCAPE '!'", [$pattern]);
                    })
                    ->orWhereHas('employer', static function (Builder $employer) use ($pattern): void {
                        $employer
                            ->whereRaw("normalized_name ILIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("canonical_name ILIKE ? ESCAPE '!'", [$pattern]);
                    });
            });
        }
    }

    private function toSummary(SourceListing $listing): ListingSummary
    {
        $snapshot = $listing->currentSnapshot;
        $salaryRanges = $snapshot === null
            ? []
            : array_values($snapshot->salaryRanges->map($this->toSalaryRange(...))->all());

        $locations = $snapshot === null ? [] : $snapshot->locations;
        $snapshotCount = (int) ($listing->getAttribute('snapshots_count') ?? 0);

        return new ListingSummary(
            id: $listing->id,
            sourceId: $listing->source_id,
            externalId: $listing->external_id,
            canonicalUrl: $listing->canonical_url,
            lifecycleStatus: $listing->lifecycle_status,
            title: $snapshot?->title,
            employerName: $listing->employer?->canonical_name,
            workMode: $snapshot?->work_mode,
            seniorityTermId: $snapshot?->seniority_term_id,
            seniorityCode: null,
            seniorityName: null,
            locations: $locations,
            salaryRanges: $salaryRanges,
            snapshotCount: $snapshotCount,
            firstSeenAt: $listing->first_seen_at->toDateTimeImmutable(),
            lastSeenAt: $listing->last_seen_at->toDateTimeImmutable(),
            missingRunCount: $listing->missing_run_count,
        );
    }

    private function toCurrentSnapshot(ListingSnapshot $snapshot): CurrentSnapshotDetail
    {
        $termsByRelation = [];

        foreach ($snapshot->terms as $term) {
            $termsByRelation[$term->relation->value][] = new SnapshotTermDetail(
                termId: $term->term_id,
                code: '',
                displayName: '',
                relation: $term->relation,
                requirement: $term->requirement,
                confidence: $term->confidence,
                evidence: $term->evidence,
            );
        }

        return new CurrentSnapshotDetail(
            id: $snapshot->id,
            snapshotNumber: $snapshot->snapshot_number,
            observedAt: $snapshot->observed_at->toDateTimeImmutable(),
            validFrom: $snapshot->valid_from->toDateTimeImmutable(),
            validTo: $snapshot->valid_to?->toDateTimeImmutable(),
            title: $snapshot->title,
            normalizedTitle: $snapshot->normalized_title,
            description: $snapshot->description,
            roleTermId: $snapshot->role_term_id,
            roleName: null,
            seniorityTermId: $snapshot->seniority_term_id,
            seniorityName: null,
            workMode: $snapshot->work_mode,
            officeFrequency: $snapshot->office_frequency,
            locations: $snapshot->locations,
            languages: $snapshot->languages,
            warnings: $snapshot->warnings,
            adapterVersion: $snapshot->adapter_version,
            parserVersion: $snapshot->parser_version,
            normalizerVersion: $snapshot->normalizer_version,
            dictionaryVersion: $snapshot->dictionary_version,
            hashVersion: $snapshot->hash_version,
            policyVersion: $snapshot->policy_version,
            contentHash: $snapshot->content_hash,
            shortContentHash: substr($snapshot->content_hash, 0, self::SHORT_HASH_LENGTH),
            salaryRanges: array_values($snapshot->salaryRanges->map($this->toSalaryRange(...))->all()),
            termsByRelation: $termsByRelation,
        );
    }

    private function toSalaryRange(SalaryRange $range): SalaryRangeSummary
    {
        return new SalaryRangeSummary(
            id: $range->id,
            contractTermId: $range->contract_term_id,
            contractLabel: $range->contract_label,
            amountMinMinor: $range->amount_min_minor,
            amountMaxMinor: $range->amount_max_minor,
            currency: $range->currency,
            period: $range->period,
            taxBasis: $range->tax_basis,
            isExplicit: $range->is_explicit,
        );
    }

    /**
     * @return array<string, list<ChangeEventDetail>>
     */
    private function loadChangesBySnapshot(string $listingId): array
    {
        $events = ListingChangeEvent::query()
            ->where('source_listing_id', $listingId)
            ->orderBy('detected_at')
            ->orderBy('id')
            ->get();

        $grouped = [];

        foreach ($events as $event) {
            $grouped[$event->new_snapshot_id][] = new ChangeEventDetail(
                id: $event->id,
                oldSnapshotId: $event->old_snapshot_id,
                newSnapshotId: $event->new_snapshot_id,
                fieldCode: $event->field_code,
                oldValue: $event->old_value,
                newValue: $event->new_value,
                materiality: $event->materiality,
                detectedAt: $event->detected_at->toDateTimeImmutable(),
            );
        }

        return $grouped;
    }

    /**
     * @return list<ObservationDetail>
     */
    private function loadRecentObservations(string $listingId): array
    {
        return array_values(ListingObservation::query()
            ->where('source_listing_id', $listingId)
            ->orderByDesc('observed_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_OBSERVATION_LIMIT)
            ->get()
            ->map(static fn (ListingObservation $observation): ObservationDetail => new ObservationDetail(
                id: $observation->id,
                runId: $observation->ingestion_run_id,
                kind: $observation->kind,
                result: $observation->result,
                httpStatus: $observation->http_status,
                availabilitySignal: $observation->availability_signal,
                snapshotId: $observation->snapshot_id,
                shortContentHash: $observation->content_hash === null
                    ? null
                    : substr($observation->content_hash, 0, self::SHORT_HASH_LENGTH),
                observedAt: $observation->observed_at->toDateTimeImmutable(),
            ))
            ->all());
    }

    /**
     * @return list<StatusEventDetail>
     */
    private function loadStatusEvents(string $listingId): array
    {
        return array_values(SourceStatusEvent::query()
            ->where('source_listing_id', $listingId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (SourceStatusEvent $event): StatusEventDetail => new StatusEventDetail(
                id: $event->id,
                fromStatus: $event->from_status,
                toStatus: $event->to_status,
                reasonCode: $event->reason_code,
                runId: $event->ingestion_run_id,
                occurredAt: $event->occurred_at->toDateTimeImmutable(),
            ))
            ->all());
    }
}
