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
use App\Modules\Listings\Domain\ListingSortKey;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SortDirection;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Listings\Infrastructure\Models\SourceStatusEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class EloquentListingReadRepository implements ListingReadRepository
{
    private const RECENT_OBSERVATION_LIMIT = 100;

    private const SHORT_HASH_LENGTH = 12;

    public function paginate(ListingPageCriteria $criteria, int $page, int $perPage): ListingInspectionPage
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        // The sorts join other tables that also have an id column, so only the listing's columns are selected.
        $query = SourceListing::query()
            ->select('source_listings.*')
            ->with(['employer', 'currentSnapshot.salaryRanges'])
            ->withCount('snapshots');

        $this->joinScore($query, $criteria);
        $this->applyCriteria($query, $criteria);
        $this->applySort($query, $criteria);

        $records = $query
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
            total: $this->total($criteria),
        );
    }

    /**
     * How many listings match the criteria. The sorting joins neither filter nor repeat a listing, so the count leaves them out.
     */
    private function total(ListingPageCriteria $criteria): int
    {
        $query = SourceListing::query();

        $this->joinScore($query, $criteria);
        $this->applyCriteria($query, $criteria);

        return $query->count('source_listings.id');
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

    public function countsBySource(array $sourceIds, array $excludedEmployerIds = []): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $query = SourceListing::query()->whereIn('source_id', $sourceIds);
        $this->excludeEmployers($query, $excludedEmployerIds);

        $rows = $query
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
     * A listing without an employer is never excluded, and NOT IN alone would drop it.
     *
     * @param  Builder<SourceListing>  $query
     * @param  list<string>  $employerIds
     */
    private function excludeEmployers(Builder $query, array $employerIds): void
    {
        if ($employerIds === []) {
            return;
        }

        $query->where(static function (Builder $allowed) use ($employerIds): void {
            $allowed->whereNull('source_listings.employer_id')
                ->orWhereNotIn('source_listings.employer_id', $employerIds);
        });
    }

    /**
     * Every ORDER BY expression is written here; the request only picks one by
     * enum case. Missing values come last in both directions, and the listing id
     * makes the order total, so a page never repeats or skips a row.
     *
     * @param  Builder<SourceListing>  $query
     */
    private function applySort(Builder $query, ListingPageCriteria $criteria): void
    {
        // Spelled out so that only these two literals can reach the raw ORDER BYs.
        $direction = $criteria->direction === SortDirection::Asc ? 'asc' : 'desc';

        match ($criteria->sort) {
            ListingSortKey::Title => $query
                ->leftJoin('listing_snapshots as sorted_snapshot', 'sorted_snapshot.id', '=', 'source_listings.current_snapshot_id')
                ->orderByRaw("lower(sorted_snapshot.title) {$direction} nulls last"),
            ListingSortKey::Source => $query->orderByRaw(
                "array_position(?::uuid[], source_listings.source_id) {$direction} nulls last",
                ['{'.implode(',', $criteria->sourceIdOrder).'}'],
            ),
            ListingSortKey::Status => $query->orderByRaw(
                "case source_listings.lifecycle_status when 'active' then 1 when 'stale' then 2 else 3 end {$direction}",
            ),
            ListingSortKey::Salary => $this->sortBySalary($query, $direction),
            ListingSortKey::Published => $query->orderByRaw("coalesce(source_listings.published_at, source_listings.last_seen_at) {$direction}"),
            ListingSortKey::LastSeen => $query->orderBy('source_listings.last_seen_at', $direction),
            ListingSortKey::Score => $criteria->scoreOwnerId === null ? $query : $query->orderByRaw("sorted_score.score {$direction} nulls last"),
        };

        $query->orderBy('source_listings.id');
    }

    /**
     * The score of a listing is the highest score among the owner's evaluations that are current: made on the listing's
     * current snapshot against the active version of one of their enabled presets, the latest of each (snapshot, version)
     * pair, and eligible. It is the rule of the feed's match reader, applied here in SQL so the score can order and
     * filter the page; a listing without such an evaluation has a null score.
     *
     * @param  Builder<SourceListing>  $query
     */
    private function joinScore(Builder $query, ListingPageCriteria $criteria): void
    {
        $wanted = $criteria->sort === ListingSortKey::Score || $criteria->minScore !== null;

        if (! $wanted || $criteria->scoreOwnerId === null) {
            return;
        }

        $latest = DB::table('match_evaluations')
            ->selectRaw('distinct on (snapshot_id, preset_version_id) preset_version_id, score, eligible')
            ->whereColumn('match_evaluations.source_listing_id', 'source_listings.id')
            ->whereColumn('match_evaluations.snapshot_id', 'source_listings.current_snapshot_id')
            ->orderBy('snapshot_id')
            ->orderBy('preset_version_id')
            ->orderByDesc('evaluated_at')
            ->orderBy('id');

        $query->leftJoinLateral(
            DB::query()
                ->fromSub($latest, 'latest')
                ->join('role_preset_versions as v', 'v.id', '=', 'latest.preset_version_id')
                ->join('role_presets as p', static function ($join): void {
                    $join->on('p.id', '=', 'v.preset_id')->on('p.active_version_id', '=', 'v.id');
                })
                ->where('p.enabled', true)
                ->whereNull('p.archived_at')
                ->where('p.owner_user_id', $criteria->scoreOwnerId)
                ->where('latest.eligible', true)
                ->selectRaw('max(latest.score) as score'),
            'sorted_score',
        );
    }

    /**
     * Amounts in different currencies or pay periods are never compared, because
     * Sift has no conversion model. Listings are grouped by currency and period,
     * PLN and monthly first, and only the amounts inside a group follow the
     * direction. A listing with several ranges is placed by its first group.
     *
     * @param  Builder<SourceListing>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function sortBySalary(Builder $query, string $direction): void
    {
        $query
            ->leftJoinLateral(
                DB::table('salary_ranges')
                    ->selectRaw('currency, period, max(coalesce(amount_max_minor, amount_min_minor)) as amount')
                    ->whereColumn('salary_ranges.snapshot_id', 'source_listings.current_snapshot_id')
                    ->groupBy('currency', 'period')
                    ->orderByRaw("currency <> 'PLN', currency, period <> 'month', period")
                    ->limit(1),
                'sorted_salary',
            )
            ->orderByRaw("sorted_salary.currency <> 'PLN' nulls last, sorted_salary.currency nulls last")
            ->orderByRaw("sorted_salary.period <> 'month' nulls last, sorted_salary.period nulls last")
            ->orderByRaw("sorted_salary.amount {$direction} nulls last");
    }

    /**
     * @param  Builder<SourceListing>  $query
     */
    private function applyCriteria(Builder $query, ListingPageCriteria $criteria): void
    {
        $this->excludeEmployers($query, $criteria->excludedEmployerIds);

        if ($criteria->minScore !== null && $criteria->scoreOwnerId !== null) {
            $query->where('sorted_score.score', '>=', $criteria->minScore);
        }

        if ($criteria->sourceId !== null) {
            $query->where('source_id', $criteria->sourceId);
        }

        if ($criteria->status !== null) {
            $query->where('lifecycle_status', $criteria->status->value);
        }

        if ($criteria->workMode !== null) {
            $workMode = $criteria->workMode->value;
            $query->whereHas('currentSnapshot', static function (Builder $snapshot) use ($workMode): void {
                $snapshot->where(static function (Builder $modes) use ($workMode): void {
                    $modes->where('work_mode', $workMode)
                        ->orWhereRaw('work_modes @> ?::jsonb', [json_encode([$workMode], JSON_THROW_ON_ERROR)]);
                });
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
            publishedAt: $listing->published_at?->toDateTimeImmutable(),
            employerId: $listing->employer_id,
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
            warnings: $this->warnings($snapshot->warnings),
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
            workModes: array_values(array_filter(array_map(static fn (string $mode): ?ListingWorkMode => ListingWorkMode::tryFrom($mode), $snapshot->work_modes ?? []))),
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

    /**
     * Stored warnings in one shape. Rows written before adapter warnings were
     * normalised hold bare code strings, or `unmapped_term:<type>:<code>`; the
     * rows stay as they are and are read as {code, field, detail}.
     *
     * @param  list<string|array{code: string, field: ?string, detail: ?string}>  $stored
     * @return list<array{code: string, field: ?string, detail: ?string}>
     */
    private function warnings(array $stored): array
    {
        $warnings = [];

        foreach ($stored as $warning) {
            if (is_array($warning)) {
                $warnings[] = $warning;

                continue;
            }

            if (str_starts_with($warning, 'unmapped_term:')) {
                [$type, $term] = array_pad(explode(':', substr($warning, strlen('unmapped_term:')), 2), 2, '');
                $warnings[] = ['code' => 'unmapped_term', 'field' => $type === '' ? null : $type, 'detail' => $term === '' ? null : $term];

                continue;
            }

            $warnings[] = ['code' => $warning, 'field' => null, 'detail' => null];
        }

        return $warnings;
    }
}
