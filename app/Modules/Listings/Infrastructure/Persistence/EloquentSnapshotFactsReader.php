<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Application\Data\SnapshotSalaryFact;
use App\Modules\Listings\Application\Data\SnapshotTermFact;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Reads snapshot facts for consumers outside Listings. A snapshot is read
 * through plain rows and a few batched queries instead of Eloquent models: a
 * preview reads the whole stock, and hydrating models and parsing dates for
 * four tables per row costs several times more than the queries do.
 *
 * Every read, one snapshot or a chunk, ends in the same `assemble()`, so the
 * facts of a snapshot are the same whichever way it was read.
 */
final class EloquentSnapshotFactsReader implements SnapshotFactsReader
{
    private const LISTING_COLUMNS = ['id', 'source_id', 'current_snapshot_id', 'lifecycle_status', 'published_at', 'first_seen_at', 'last_seen_at', 'removed_at'];

    private const SNAPSHOT_COLUMNS = [
        'id', 'source_listing_id', 'employer_id', 'content_hash', 'hash_version', 'dictionary_version', 'title', 'normalized_title',
        'description_hash', 'role_term_id', 'seniority_term_id', 'work_mode', 'work_modes', 'office_frequency', 'office_days_per_week', 'locations', 'languages', 'published_at', 'expires_at',
    ];

    public function find(string $snapshotId): ?SnapshotFacts
    {
        $snapshot = DB::table('listing_snapshots')->select(self::SNAPSHOT_COLUMNS)->where('id', $snapshotId)->first();

        if ($snapshot === null) {
            return null;
        }

        $listing = DB::table('source_listings')->select(self::LISTING_COLUMNS)->where('id', $snapshot->source_listing_id)->first();

        if ($listing === null) {
            return null;
        }

        return $this->assemble([[$listing, $snapshot]], $this->sourceCodes())[0] ?? null;
    }

    public function currentFactsChunks(int $size): iterable
    {
        $sourceCodes = $this->sourceCodes();
        $listings = DB::table('source_listings')
            ->select(self::LISTING_COLUMNS)
            ->whereNotNull('current_snapshot_id')
            ->where('lifecycle_status', '!=', LifecycleStatus::Removed->value)
            ->orderBy('id');

        foreach ($listings->lazyById($size)->chunk($size) as $chunk) {
            $listingRows = array_values($chunk->all());
            $snapshots = DB::table('listing_snapshots')
                ->select(self::SNAPSHOT_COLUMNS)
                ->whereIn('id', array_map(static fn (stdClass $listing): string => (string) $listing->current_snapshot_id, $listingRows))
                ->get()
                ->keyBy('id');
            $pairs = [];

            foreach ($listingRows as $listing) {
                $snapshot = $snapshots->get($listing->current_snapshot_id);

                if ($snapshot instanceof stdClass) {
                    $pairs[] = [$listing, $snapshot];
                }
            }

            $facts = $this->assemble($pairs, $sourceCodes);

            if ($facts !== []) {
                yield $facts;
            }
        }
    }

    public function currentForListings(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        $listingRows = DB::table('source_listings')
            ->select(self::LISTING_COLUMNS)
            ->whereIn('id', $listingIds)
            ->whereNotNull('current_snapshot_id')
            ->orderBy('id')
            ->get()
            ->all();

        if ($listingRows === []) {
            return [];
        }

        $snapshots = DB::table('listing_snapshots')
            ->select(self::SNAPSHOT_COLUMNS)
            ->whereIn('id', array_map(static fn (stdClass $listing): string => (string) $listing->current_snapshot_id, $listingRows))
            ->get()
            ->keyBy('id');

        $pairs = [];

        foreach ($listingRows as $listing) {
            $snapshot = $snapshots->get($listing->current_snapshot_id);

            if ($snapshot instanceof stdClass) {
                $pairs[] = [$listing, $snapshot];
            }
        }

        $facts = [];

        foreach ($this->assemble($pairs, $this->sourceCodes()) as $item) {
            $facts[$item->listingId] = $item;
        }

        return $facts;
    }

    public function currentSnapshotIdChunks(int $size): iterable
    {
        $query = DB::table('source_listings')
            ->select(['id', 'current_snapshot_id'])
            ->whereNotNull('current_snapshot_id')
            ->where('lifecycle_status', '!=', LifecycleStatus::Removed->value)
            ->orderBy('id');

        $chunk = [];

        foreach ($query->lazyById($size) as $listing) {
            $chunk[] = (string) $listing->current_snapshot_id;

            if (count($chunk) === $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    /**
     * @return array<string, string> source code by source id
     */
    private function sourceCodes(): array
    {
        $codes = [];

        foreach (DB::table('sources')->pluck('code', 'id') as $id => $code) {
            $codes[(string) $id] = (string) $code;
        }

        return $codes;
    }

    /**
     * @param  list<array{0: stdClass, 1: stdClass}>  $pairs  a listing row and the snapshot row to describe
     * @param  array<string, string>  $sourceCodes
     * @return list<SnapshotFacts>
     */
    private function assemble(array $pairs, array $sourceCodes): array
    {
        if ($pairs === []) {
            return [];
        }

        $snapshotIds = array_map(static fn (array $pair): string => (string) $pair[1]->id, $pairs);
        $listingIds = array_map(static fn (array $pair): string => (string) $pair[0]->id, $pairs);
        $employerIds = [];

        foreach ($pairs as [, $snapshot]) {
            if ($snapshot->employer_id !== null) {
                $employerIds[(string) $snapshot->employer_id] = true;
            }
        }

        $salaries = DB::table('salary_ranges')
            ->select(['snapshot_id', 'amount_min_minor', 'amount_max_minor', 'currency', 'period', 'tax_basis', 'contract_term_id'])
            ->whereIn('snapshot_id', $snapshotIds)
            ->orderBy('id')
            ->get()
            ->groupBy('snapshot_id');
        $terms = DB::table('snapshot_terms')
            ->select(['snapshot_id', 'term_id', 'relation', 'requirement'])
            ->whereIn('snapshot_id', $snapshotIds)
            ->orderBy('id')
            ->get()
            ->groupBy('snapshot_id');
        $employers = $employerIds === []
            ? new Collection
            : DB::table('employers')->select(['id', 'canonical_name', 'normalized_name', 'match_name', 'domain', 'is_agency'])->whereIn('id', array_keys($employerIds))->get()->keyBy('id');
        $material = $this->lastMaterialChanges($listingIds);
        $facts = [];

        foreach ($pairs as [$listing, $snapshot]) {
            $employer = $snapshot->employer_id === null ? null : $employers->get($snapshot->employer_id);

            $facts[] = new SnapshotFacts(
                snapshotId: (string) $snapshot->id,
                listingId: (string) $listing->id,
                sourceId: (string) $listing->source_id,
                sourceCode: $sourceCodes[(string) $listing->source_id] ?? '',
                isCurrent: $listing->current_snapshot_id === $snapshot->id,
                lifecycleStatus: LifecycleStatus::from((string) $listing->lifecycle_status),
                contentHash: (string) $snapshot->content_hash,
                hashVersion: (string) $snapshot->hash_version,
                dictionaryVersion: (string) $snapshot->dictionary_version,
                title: (string) $snapshot->title,
                roleTermId: $snapshot->role_term_id === null ? null : (string) $snapshot->role_term_id,
                seniorityTermId: $snapshot->seniority_term_id === null ? null : (string) $snapshot->seniority_term_id,
                workMode: $snapshot->work_mode === null ? null : ListingWorkMode::from((string) $snapshot->work_mode),
                officeFrequency: $snapshot->office_frequency === null ? null : (string) $snapshot->office_frequency,
                locations: $this->locations($snapshot->locations),
                languages: $this->languages($snapshot->languages),
                employerName: $employer instanceof stdClass ? (string) $employer->canonical_name : null,
                employerIsAgency: $employer instanceof stdClass && $employer->is_agency !== null ? (bool) $employer->is_agency : null,
                publishedAt: $this->moment($snapshot->published_at ?? $listing->published_at),
                firstSeenAt: new DateTimeImmutable((string) $listing->first_seen_at),
                lastSeenAt: new DateTimeImmutable((string) $listing->last_seen_at),
                lastMaterialChangeAt: $material[(string) $listing->id] ?? null,
                salaries: $this->salaryFacts($salaries->get($snapshot->id)),
                terms: $this->termFacts($terms->get($snapshot->id)),
                normalizedTitle: (string) $snapshot->normalized_title,
                descriptionHash: $snapshot->description_hash === null ? null : (string) $snapshot->description_hash,
                employerId: $snapshot->employer_id === null ? null : (string) $snapshot->employer_id,
                employerNormalizedName: $employer instanceof stdClass ? (string) $employer->normalized_name : null,
                employerDomain: $employer instanceof stdClass && $employer->domain !== null ? (string) $employer->domain : null,
                workModes: $this->workModes($snapshot->work_modes ?? null),
                officeDaysPerWeek: $snapshot->office_days_per_week === null ? null : (int) $snapshot->office_days_per_week,
                employerMatchName: $employer instanceof stdClass ? (string) $employer->match_name : null,
                expiresAt: $this->moment($snapshot->expires_at),
                removedAt: $this->moment($listing->removed_at),
            );
        }

        return $facts;
    }

    /**
     * @return list<ListingWorkMode>
     */
    private function workModes(mixed $stored): array
    {
        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;
        $modes = [];

        foreach (is_array($decoded) ? $decoded : [] as $value) {
            $mode = is_string($value) ? ListingWorkMode::tryFrom($value) : null;

            if ($mode !== null && ! in_array($mode, $modes, true)) {
                $modes[] = $mode;
            }
        }

        return $modes;
    }

    /**
     * @param  Collection<int, stdClass>|null  $rows
     * @return list<SnapshotSalaryFact>
     */
    private function salaryFacts(?Collection $rows): array
    {
        $facts = [];

        foreach ($rows ?? [] as $row) {
            $facts[] = new SnapshotSalaryFact(
                minMinor: $row->amount_min_minor === null ? null : (int) $row->amount_min_minor,
                maxMinor: $row->amount_max_minor === null ? null : (int) $row->amount_max_minor,
                currency: (string) $row->currency,
                period: SalaryPeriod::from((string) $row->period),
                taxBasis: TaxBasis::from((string) $row->tax_basis),
                contractTermId: $row->contract_term_id === null ? null : (string) $row->contract_term_id,
            );
        }

        return $facts;
    }

    /**
     * @param  Collection<int, stdClass>|null  $rows
     * @return list<SnapshotTermFact>
     */
    private function termFacts(?Collection $rows): array
    {
        $facts = [];

        foreach ($rows ?? [] as $row) {
            $facts[] = new SnapshotTermFact(
                termId: (string) $row->term_id,
                relation: TermRelation::from((string) $row->relation),
                requirement: TermRequirement::from((string) $row->requirement),
            );
        }

        return $facts;
    }

    private function moment(mixed $stored): ?DateTimeImmutable
    {
        return is_string($stored) ? new DateTimeImmutable($stored) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function locations(mixed $stored): array
    {
        $decoded = is_string($stored) ? json_decode($stored, true) : null;
        $locations = [];

        foreach (is_array($decoded) ? $decoded : [] as $location) {
            if (! is_array($location)) {
                continue;
            }

            $entry = [];

            foreach ($location as $key => $value) {
                $entry[(string) $key] = $value;
            }

            $locations[] = $entry;
        }

        return $locations;
    }

    /**
     * @return list<string>
     */
    private function languages(mixed $stored): array
    {
        $decoded = is_string($stored) ? json_decode($stored, true) : null;
        $languages = [];

        foreach (is_array($decoded) ? $decoded : [] as $language) {
            if (is_string($language)) {
                $languages[] = $language;
            }
        }

        return $languages;
    }

    /**
     * @param  list<string>  $listingIds
     * @return array<string, DateTimeImmutable>
     */
    private function lastMaterialChanges(array $listingIds): array
    {
        $rows = DB::table('listing_change_events')
            ->whereIn('source_listing_id', $listingIds)
            ->where('materiality', ChangeMateriality::Material->value)
            ->groupBy('source_listing_id')
            ->selectRaw('source_listing_id, max(detected_at) as latest')
            ->get();

        $latest = [];

        foreach ($rows as $row) {
            $latest[(string) $row->source_listing_id] = new DateTimeImmutable((string) $row->latest);
        }

        return $latest;
    }
}
